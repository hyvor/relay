package main

import (
	"context"
	"log/slog"
	"os"
	"os/signal"
	"syscall"

	"github.com/getsentry/sentry-go"
	"github.com/joho/godotenv"
)

func loadEnvFiles() {
	godotenv.Load()
}

func main() {

	loadEnvFiles()

	sentryEnabled := initSentry()
	if sentryEnabled {
		defer flushSentry()
		defer func() {
			if r := recover(); r != nil {
				sentry.CurrentHub().Recover(r)
				flushSentry()
				panic(r)
			}
		}()
	}

	configureOutboundDNSResolver()

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	// logger
	var logHandler slog.Handler = slog.NewTextHandler(os.Stdout, nil)
	if sentryEnabled {
		logHandler = newSentrySlogHandler(logHandler, slog.LevelError)
	}
	logger := slog.New(logHandler)

	// serviceState holds the state of the services (ex: email workers, etc.)
	serviceState := NewServiceState(ctx, logger)

	// starting the local HTTP server so that symfony can call it to update the state if config changes
	StartHttpServer(ctx, serviceState)

	// tries to call /state symfony endpoint and get the state of the Go backend
	// and initialize the serviceState
	serviceState.Initialize()

	<-ctx.Done()

	serviceState.Logger.Info("Received shutdown signal, stopping services...")
}
