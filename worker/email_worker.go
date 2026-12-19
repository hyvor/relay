package main

import (
	"context"
	"database/sql"
	"errors"
	"log/slog"
	"sync"
	"time"
)

type EmailWorkersPool struct {
	ctx        context.Context
	mu         sync.Mutex
	wg         sync.WaitGroup
	cancelFunc context.CancelFunc
	logger     *slog.Logger
	metrics    *Metrics
	cache      *SharedCache
}

func NewEmailWorkersPool(
	ctx context.Context,
	logger *slog.Logger,
	metrics *Metrics,
) *EmailWorkersPool {
	pool := &EmailWorkersPool{
		ctx:     ctx,
		logger:  logger.With("component", "email_workers_pool"),
		metrics: metrics,
	}

	go func() {
		<-ctx.Done()
		pool.logger.Info("Stopping email workers pool")

		pool.mu.Lock()
		defer pool.mu.Unlock()
		pool.stopWorkersLocked()
	}()

	return pool
}

// Starts or restarts the email workers state.
func (pool *EmailWorkersPool) Set(
	ips []GoStateIp,
	workersPerIp int,
	instanceDomain string,
) {
	pool.mu.Lock()
	defer pool.mu.Unlock()

	if pool.ctx.Err() != nil {
		return
	}

	pool.stopWorkersLocked()

	db, err := sql.Open("postgres", LoadDBConfig().DSN())
	if err != nil {
		pool.logger.Error("Failed to open the shared cache database handle", "error", err)
	} else {
		db.SetMaxOpenConns(sharedCacheMaxOpenConns)
	}
	pool.cache = NewSharedCache(db)

	ctx, cancel := context.WithCancel(pool.ctx)
	pool.cancelFunc = cancel

	pool.logger.Info(
		"Starting email workers",
		"total_ips", len(ips),
		"total_workers", len(ips)*workersPerIp,
	)

	for i, ip := range ips {
		for j := range workersPerIp {
			pool.wg.Add(1)
			worker := NewEmailWorker(
				ctx,
				i+j,
				&pool.wg,
				LoadDBConfig(),
				pool.logger,
				pool.metrics,
				ip,
				instanceDomain,
				pool.cache,
			)
			go worker.Start()
		}
	}

}

// stopWorkersLocked requires pool.mu to be held.
func (pool *EmailWorkersPool) stopWorkersLocked() {
	if pool.cancelFunc != nil {
		pool.cancelFunc()
		pool.cancelFunc = nil
	}

	pool.wg.Wait()

	if pool.cache != nil {
		pool.cache.Close()
		pool.cache = nil
	}
}

type EmailWorker struct {
	ctx            context.Context
	id             int
	wg             *sync.WaitGroup
	dbConfig       *DBConfig
	logger         *slog.Logger
	metrics        *Metrics
	ip             GoStateIp
	instanceDomain string
	contentStore   SendContentStore
	cache          *SharedCache

	// mocks
	ProcessSendFunc         func(conn *sql.DB) error
	FetchContentFunc        func(uuid string) (string, error)
	AttemptSendToDomainFunc func(
		domainWg *sync.WaitGroup,
		domainQueryMutex *sync.Mutex,
		attemptCh chan<- AttemptData,
		send *SendRow,
		domain string,
		recipients []*RecipientRow,
		sendTx *SendTransaction,
	)
	SendEmailContextFunc func(context.Context, *SendRow, []*RecipientRow, string, string, int, string, string, string) *SendResult
}

var NewEmailWorker = newEmailWorker

func newEmailWorker(
	ctx context.Context,
	id int,
	wg *sync.WaitGroup,
	dbConfig *DBConfig,
	logger *slog.Logger,
	metrics *Metrics,
	ip GoStateIp,
	instanceDomain string,
	cache *SharedCache,
) *EmailWorker {
	contentStore, err := NewSendContentStore()
	if err != nil {
		logger.Error(
			"Failed to initialize send content store",
			"error", err,
		)
	}

	worker := &EmailWorker{
		ctx:            ctx,
		id:             id,
		wg:             wg,
		dbConfig:       dbConfig,
		logger:         logger.With("worker_id", id, "ip", ip.Ip),
		metrics:        metrics,
		ip:             ip,
		instanceDomain: instanceDomain,
		contentStore:   contentStore,
		cache:          cache,
	}

	worker.FetchContentFunc = worker.fetchContent
	worker.ProcessSendFunc = worker.processSend
	worker.AttemptSendToDomainFunc = worker.attemptSendToDomain
	worker.SendEmailContextFunc = func(
		ctx context.Context,
		send *SendRow,
		recipients []*RecipientRow,
		rcptDomain, instanceDomain string,
		ipId int,
		ip, privateIp, ptr string,
	) *SendResult {
		return sendEmailHandlerContext(ctx, worker.cache, send, recipients, rcptDomain, instanceDomain, ipId, ip, privateIp, ptr)
	}

	return worker
}

func (worker *EmailWorker) Start() {

	defer worker.wg.Done()

	conn, err := NewRetryingDbConn(
		worker.ctx,
		worker.dbConfig,
		worker.logger,
	)
	if err != nil {
		return
	}
	defer conn.Close()

	for {

		select {
		case <-worker.ctx.Done():
			worker.logger.Info("Email worker stopped by context cancellation")
			return
		default:
			worker.ProcessSendFunc(conn)
		}

	}

}

// how long to wait before retrying a send when its content could not be fetched
const CONTENT_FETCH_RETRY_INTERVAL = "20 seconds"

type AttemptData struct {
	result        *SendResult
	SendAttemptId int
	Error         error
}

// gets the raw MIME message from local API
func (worker *EmailWorker) fetchContent(uuid string) (string, error) {
	if worker.contentStore == nil {
		return "", errors.New("send content store is not initialized")
	}

	return worker.contentStore.GetRaw(worker.ctx, uuid)
}

// This tries to handle one send within a transaction.
// The select statement uses FOR UPDATE SKIP LOCKED,
// which skips locked rows in other queries until the current transaction is committed or rolled back.
func (worker *EmailWorker) processSend(conn *sql.DB) error {

	sendTx, err := NewSendTransaction(worker.ctx, conn)

	if err != nil {
		worker.logger.Error(
			"Email worker failed to create a new send transaction",
			"error", err,
		)
		time.Sleep(1 * time.Second)
		return err
	}

	send, recipients, err := sendTx.FetchSend(worker.ip.Id)

	if err != nil {

		if errors.Is(err, sql.ErrNoRows) {
			worker.logger.Debug(
				"Email worker found no sends to process. Retrying in 1 second",
				"queue_id", worker.ip.QueueId,
			)
			time.Sleep(1 * time.Second)
			sendTx.Rollback()
			return err
		}

		worker.logger.Error(
			"Email worker failed to fetch a send",
			"error", err,
		)
		time.Sleep(1 * time.Second)
		sendTx.Rollback()
		return err
	}

	recipientsByDomain := getRecipientsGroupedByDomain(recipients)

	rawEmail, err := worker.FetchContentFunc(send.Uuid)
	if err != nil {
		if errors.Is(err, ErrSendContentNotFound) {
			return worker.failSendWithoutContent(sendTx, send, recipientsByDomain, err)
		}

		worker.logger.Error(
			"Email worker failed to fetch send content from storage. Requeuing",
			"error", err,
			"send_uuid", send.Uuid,
		)

		// Rolling back would make the send immediately available again, and the next
		// worker would fetch the same send and fail the same way (infinite loop).
		// The storage is probably temporarily down. Requeue it for later
		// (send_after is pushed forward by 20 seconds) and commit.
		if requeueErr := sendTx.RequeueSendAfter(send.Id, CONTENT_FETCH_RETRY_INTERVAL); requeueErr != nil {
			worker.logger.Error(
				"Email worker failed to requeue send after content fetch failure",
				"error", requeueErr,
				"send_id", send.Id,
			)
			sendTx.Rollback()
			return requeueErr
		}

		if commitErr := sendTx.Commit(); commitErr != nil {
			worker.logger.Error(
				"Email worker failed to commit requeue after content fetch failure",
				"error", commitErr,
				"send_id", send.Id,
			)
			sendTx.Rollback()
			return commitErr
		}

		time.Sleep(1 * time.Second)
		return err
	}

	send.RawEmail = rawEmail

	var sendAttemptIds []int
	attemptCh := make(chan AttemptData, len(recipients))

	domainsCount := len(recipientsByDomain)
	domainWg := sync.WaitGroup{}
	domainWg.Add(domainsCount)
	domainQueryMutex := &sync.Mutex{}

	for domain, rcpts := range recipientsByDomain {
		go worker.AttemptSendToDomainFunc(
			&domainWg,
			domainQueryMutex,
			attemptCh,
			send,
			domain,
			rcpts,
			sendTx,
		)
	}

	go func() {
		domainWg.Wait()
		close(attemptCh)
	}()

	// 0 means not requeued the send again
	// otherwise it is set to the new try count for requeuing
	requeingTryCount := 0

	var attemptErr error
	for attempt := range attemptCh {
		if attempt.Error != nil {
			if attemptErr == nil {
				attemptErr = attempt.Error
			}
			continue
		} else {
			sendAttemptIds = append(sendAttemptIds, attempt.SendAttemptId)

			var hasDeferred = false
			for _, rcptResult := range attempt.result.RcptResults {
				code := rcptResult.ToRecipientStatus()
				if code == RecipientStatusDeferred {
					hasDeferred = true
					break
				}
			}

			if hasDeferred {
				requeingTryCount = attempt.result.NewTryCount
			}
		}
	}
	if attemptErr != nil {
		sendTx.Rollback()
		return attemptErr
	}

	if requeingTryCount > 0 {
		err = sendTx.RequeueSend(send.Id, requeingTryCount)
	} else {
		err = sendTx.MarkSendAsDone(send.Id)
	}

	if err != nil {
		worker.logger.Error("Email worker failed to finalize send: "+err.Error(), "send_id", send.Id)
		sendTx.Rollback()
		return err
	}

	commitErr := sendTx.Commit()

	if commitErr != nil {
		worker.logger.Error("Email worker failed to commit batch: "+commitErr.Error(), "send_id", send.Id)
		sendTx.Rollback()
		return commitErr
	}

	go notifySendAttemptsToSymfony(worker.ctx, sendAttemptIds, worker.logger)

	time.Sleep(50 * time.Millisecond)

	return nil

}

// The send content does not exist, so the send can never be delivered.
// Fail all recipients immediately (one failed attempt per domain, so webhooks/events
// are handled the same way as other failures) and do not requeue.
func (worker *EmailWorker) failSendWithoutContent(
	sendTx *SendTransaction,
	send *SendRow,
	recipientsByDomain map[string][]*RecipientRow,
	fetchErr error,
) error {
	worker.logger.Error(
		"Email worker could not find send content. Failing the send",
		"error", fetchErr,
		"send_uuid", send.Uuid,
	)

	var sendAttemptIds []int

	for domain, rcpts := range recipientsByDomain {
		tryCount := 0
		for _, rcpt := range rcpts {
			tryCount = max(tryCount, rcpt.TryCount)
		}

		result := &SendResult{
			SentFromIpId: worker.ip.Id,
			SentFromIp:   worker.ip.Ip,
			Domain:       domain,
			QueueName:    send.QueueName,
			NewTryCount:  tryCount + 1,
		}
		result.SetAllRcptResultsFailed(rcpts, "send content not found")

		attemptId, err := sendTx.RecordAttempt(send, rcpts, result)
		if err != nil {
			worker.logger.Error("Email worker failed to record failed attempt: "+err.Error(), "send_id", send.Id)
			sendTx.Rollback()
			return err
		}
		sendAttemptIds = append(sendAttemptIds, attemptId)
	}

	if err := sendTx.MarkSendAsDone(send.Id); err != nil {
		worker.logger.Error("Email worker failed to finalize send: "+err.Error(), "send_id", send.Id)
		sendTx.Rollback()
		return err
	}

	if err := sendTx.Commit(); err != nil {
		worker.logger.Error("Email worker failed to commit failed send: "+err.Error(), "send_id", send.Id)
		sendTx.Rollback()
		return err
	}

	go notifySendAttemptsToSymfony(worker.ctx, sendAttemptIds, worker.logger)

	return nil
}

func (worker *EmailWorker) attemptSendToDomain(
	domainWg *sync.WaitGroup,
	domainQueryMutex *sync.Mutex,
	attemptCh chan<- AttemptData,
	send *SendRow,
	domain string,
	recipients []*RecipientRow,
	sendTx *SendTransaction,
) {

	defer domainWg.Done()

	worker.logger.Info(
		"Email worker processing send for domain",
		"send_id", send.Id,
		"domain", domain,
		"recipients", len(recipients),
	)

	result := worker.SendEmailContextFunc(worker.ctx, send, recipients, domain, worker.instanceDomain, worker.ip.Id, worker.ip.Ip, worker.ip.PrivateIp, worker.ip.Ptr)

	// get the lock before calling the DB
	domainQueryMutex.Lock()
	defer domainQueryMutex.Unlock()

	sendAttemptId, err := sendTx.RecordAttempt(
		send,
		recipients,
		result,
	)

	if err != nil {
		worker.logger.Error(
			"Email worker failed to record send attempt",
			"send_id", send.Id,
			"domain", domain,
			"error", err,
		)

		attemptCh <- AttemptData{
			result:        nil,
			SendAttemptId: 0,
			Error:         err,
		}

		return
	}

	updateEmailMetricsFromSendResult(worker.metrics, result)

	attemptCh <- AttemptData{
		result:        result,
		SendAttemptId: sendAttemptId,
		Error:         nil,
	}

}

func getRecipientsGroupedByDomain(rcpts []*RecipientRow) map[string][]*RecipientRow {
	recipientsByDomain := make(map[string][]*RecipientRow)

	for _, rcpt := range rcpts {
		domain := getDomainFromEmail(rcpt.Address)
		if _, exists := recipientsByDomain[domain]; !exists {
			recipientsByDomain[domain] = []*RecipientRow{}
		}
		recipientsByDomain[domain] = append(recipientsByDomain[domain], rcpt)
	}

	return recipientsByDomain
}

func notifySendAttemptsToSymfony(
	ctx context.Context,
	sendAttemptIds []int,
	logger *slog.Logger,
) {
	if len(sendAttemptIds) == 0 {
		return
	}

	err := CallLocalApi(
		ctx,
		"POST",
		"/send-attempts/done",
		map[string]interface{}{
			"send_attempt_ids": sendAttemptIds,
		},
		nil,
	)
	if err != nil {
		logger.Error(
			"Email worker failed to notify send attempt done via local API",
			"send_attempt_ids", sendAttemptIds,
			"error", err,
		)
	}
}

func updateEmailMetricsFromSendResult(
	metrics *Metrics,
	sendResult *SendResult,
) {

	metrics.emailSendAttemptsTotal.WithLabelValues(
		sendResult.QueueName,
		sendResult.SentFromIp,
		sendResultToAttemptStatus(sendResult),
	).Inc()

	metrics.emailDeliveryDurationSeconds.WithLabelValues(
		sendResult.QueueName,
		sendResult.SentFromIp,
	).Observe(sendResult.Duration.Seconds())

}
