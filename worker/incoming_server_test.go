package main

import (
	"context"
	"net"
	"net/smtp"
	"net/textproto"
	"strings"
	"testing"
	"time"

	"github.com/hyvor/relay/worker/smtp_interface"
	"github.com/stretchr/testify/assert"
)

type fakeAddr struct {
	network string
	addr    string
}

func (f fakeAddr) Network() string { return f.network }
func (f fakeAddr) String() string  { return f.addr }

func TestIncomingServer(t *testing.T) {

	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()

	server := &IncomingMailServer{
		ctx:     ctx,
		logger:  slogDiscard(),
		metrics: newMetrics(),
	}

	originalSmtpServerPort1 := smtpServerPort1
	originalSmtpServerPort2 := smtpServerPort2

	smtpServerPort1 = ":25251"
	smtpServerPort2 = ":25252"
	defer func() {
		smtpServerPort1 = originalSmtpServerPort1
		smtpServerPort2 = originalSmtpServerPort2
	}()

	go server.Set("example.com", 2, GoStateMailTls{Enabled: false})

	time.Sleep(100 * time.Millisecond)

	// send SMTP message to localhost:25251
	conn, err := smtp.Dial("localhost:25251")
	assert.NoError(t, err)

	err = conn.Mail("sender@example.com")
	assert.NoError(t, err)

	err = conn.Rcpt("recipient@example.com")
	assert.NoError(t, err)

	w, err := conn.Data()
	assert.NoError(t, err)

	_, err = w.Write([]byte("Subject: Test email\r\n\r\nThis is a test email."))
	assert.NoError(t, err)

	err = w.Close()
	assert.NoError(t, err)

	err = conn.Quit()
	assert.NoError(t, err)

	conn.Close()

	// RCPT validation
	conn, err = smtp.Dial("localhost:25251")
	assert.NoError(t, err)

	err = conn.Mail("sender@example.com")
	assert.NoError(t, err)

	err = conn.Rcpt("recipient@example.org")
	var smtpErr *textproto.Error
	if assert.ErrorAs(t, err, &smtpErr) {
		assert.Equal(t, 451, smtpErr.Code)
		assert.Equal(t, "4.0.0 this SMTP server only accepts emails for example.com", smtpErr.Msg)
	}

	conn.Close()

	// AUTH
	conn, err = smtp.Dial("localhost:25252")
	assert.NoError(t, err)

	err = conn.Auth(smtp.PlainAuth("", "user", "password", "localhost"))
	assert.NoError(t, err)

}

func TestIncomingServer_HandlesApiKeyCallsSynchronously(t *testing.T) {

	session := &Session{
		logger: slogDiscard(),
		incomingMail: IncomingMail{
			ApiKey:   "test-api-key",
			ClientIp: "203.0.113.5",
		},
		metrics: newMetrics(),
	}

	var calledApiKey string
	var calledApiRequest *smtp_interface.ApiRequest
	var calledClientIp string

	CallConsoleSendApi = func(
		ctx context.Context,
		apiKey string,
		body *smtp_interface.ApiRequest,
		clientIp string,
	) error {
		calledApiKey = apiKey
		calledApiRequest = body
		calledClientIp = clientIp
		return nil
	}

	reader := strings.NewReader("Subject: Test email\r\nFrom: sender@example.com\r\n\r\nThis is a test email.")

	err := session.Data(reader)
	assert.NoError(t, err)

	assert.Equal(t, "test-api-key", calledApiKey)
	assert.NotNil(t, calledApiRequest)
	assert.Equal(t, "Test email", calledApiRequest.Subject)
	assert.Equal(t, "This is a test email.", calledApiRequest.BodyText)
	assert.Equal(t, "203.0.113.5", calledClientIp)

}

func TestClientIpFromAddr(t *testing.T) {

	assert.Equal(t, "", clientIpFromAddr(nil))

	tcp := &net.TCPAddr{IP: net.ParseIP("203.0.113.5"), Port: 1234}
	assert.Equal(t, "203.0.113.5", clientIpFromAddr(tcp))

	assert.Equal(t, "203.0.113.7", clientIpFromAddr(fakeAddr{network: "tcp", addr: "203.0.113.7:25"}))

	assert.Equal(t, "/tmp/socket", clientIpFromAddr(fakeAddr{network: "unix", addr: "/tmp/socket"}))
}

func TestIncomingServer_CapturesClientIp(t *testing.T) {

	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()

	server := &IncomingMailServer{
		ctx:     ctx,
		logger:  slogDiscard(),
		metrics: newMetrics(),
	}

	originalSmtpServerPort1 := smtpServerPort1
	originalSmtpServerPort2 := smtpServerPort2

	smtpServerPort1 = ":25351"
	smtpServerPort2 = ":25352"
	defer func() {
		smtpServerPort1 = originalSmtpServerPort1
		smtpServerPort2 = originalSmtpServerPort2
	}()

	var capturedClientIp string
	CallConsoleSendApi = func(
		ctx context.Context,
		apiKey string,
		body *smtp_interface.ApiRequest,
		clientIp string,
	) error {
		capturedClientIp = clientIp
		return nil
	}

	go server.Set("example.com", 2, GoStateMailTls{Enabled: false})
	time.Sleep(100 * time.Millisecond)

	conn, err := smtp.Dial("localhost:25352")
	assert.NoError(t, err)

	err = conn.Auth(smtp.PlainAuth("", "user", "test-api-key", "localhost"))
	assert.NoError(t, err)

	err = conn.Mail("sender@example.com")
	assert.NoError(t, err)

	err = conn.Rcpt("recipient@example.org")
	assert.NoError(t, err)

	w, err := conn.Data()
	assert.NoError(t, err)

	_, err = w.Write([]byte("Subject: Test email\r\nFrom: sender@example.com\r\n\r\nThis is a test email."))
	assert.NoError(t, err)

	err = w.Close()
	assert.NoError(t, err)

	conn.Quit()
	conn.Close()

	// loopback connection: client IP should be 127.0.0.1 or ::1
	assert.True(t, capturedClientIp == "127.0.0.1" || capturedClientIp == "::1",
		"expected loopback IP, got %q", capturedClientIp)
}

// RFC 5321 §4.5.3.2.7: the server should wait at least 5 minutes for the next command
func TestIncomingServer_TimeoutsAreRfcCompliant(t *testing.T) {
	assert.GreaterOrEqual(t, smtpServerReadTimeout, 5*time.Minute)
	assert.GreaterOrEqual(t, smtpServerWriteTimeout, 5*time.Minute)
}

func TestIncomingServer_IdleClientTimesOut(t *testing.T) {

	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()

	server := &IncomingMailServer{
		ctx:     ctx,
		logger:  slogDiscard(),
		metrics: newMetrics(),
	}

	originalSmtpServerPort1 := smtpServerPort1
	originalSmtpServerPort2 := smtpServerPort2
	originalReadTimeout := smtpServerReadTimeout

	smtpServerPort1 = ":25451"
	smtpServerPort2 = ":25452"
	smtpServerReadTimeout = 100 * time.Millisecond
	defer func() {
		smtpServerPort1 = originalSmtpServerPort1
		smtpServerPort2 = originalSmtpServerPort2
		smtpServerReadTimeout = originalReadTimeout
	}()

	go server.Set("example.com", 1, GoStateMailTls{Enabled: false})

	time.Sleep(100 * time.Millisecond)

	conn, err := net.Dial("tcp", "localhost:25451")
	assert.NoError(t, err)
	defer conn.Close()

	conn.SetDeadline(time.Now().Add(5 * time.Second))
	text := textproto.NewConn(conn)

	_, _, err = text.ReadResponse(220)
	assert.NoError(t, err)

	// send nothing; the server closes the connection with 421 4.4.2
	code, msg, err := text.ReadResponse(421)
	assert.NoError(t, err)
	assert.Equal(t, 421, code)
	assert.Contains(t, msg, "4.4.2")
}
