package main

import (
	"context"
	"fmt"
	"log/slog"
	"os"
	"strings"
	"time"

	"github.com/getsentry/sentry-go"
)

// sentryEnabled is set by initSentry when a SENTRY_DSN is configured.
var sentryEnabled bool

// initializes Sentry if SENTRY_DSN is set.
// All other functions in this file are no-ops when Sentry is not enabled.
func initSentry() {
	dsn := os.Getenv("SENTRY_DSN")
	if dsn == "" {
		return
	}

	err := sentry.Init(sentry.ClientOptions{
		Dsn:         dsn,
		Release:     os.Getenv("APP_VERSION"),
		Environment: os.Getenv("APP_ENV"),
	})
	if err != nil {
		fmt.Fprintf(os.Stderr, "sentry init failed: %v\n", err)
		return
	}

	sentryEnabled = true
}

// sentryRecoverAndFlush must be deferred directly (defer sentryRecoverAndFlush()),
// since recover() only works when called by the deferred function itself.
// It reports a panic to Sentry, flushes pending events, and re-panics.
func sentryRecoverAndFlush() {
	r := recover()
	if sentryEnabled {
		if r != nil {
			sentry.CurrentHub().Recover(r)
		}
		sentry.Flush(2 * time.Second)
	}
	if r != nil {
		panic(r)
	}
}

// withSentryLogHandler wraps the handler so that error logs are sent to Sentry.
func withSentryLogHandler(next slog.Handler) slog.Handler {
	if !sentryEnabled {
		return next
	}
	return newSentrySlogHandler(next, slog.LevelError)
}

// sentrySlogHandler wraps another slog.Handler and sends records
// at or above minLevel to Sentry as events.
type sentrySlogHandler struct {
	next     slog.Handler
	minLevel slog.Level
	attrs    []slog.Attr
	group    string
}

func newSentrySlogHandler(next slog.Handler, minLevel slog.Level) *sentrySlogHandler {
	return &sentrySlogHandler{next: next, minLevel: minLevel}
}

func (h *sentrySlogHandler) Enabled(ctx context.Context, level slog.Level) bool {
	return level >= h.minLevel || h.next.Enabled(ctx, level)
}

func (h *sentrySlogHandler) Handle(ctx context.Context, record slog.Record) error {
	if record.Level >= h.minLevel {
		h.capture(record)
	}
	if h.next.Enabled(ctx, record.Level) {
		return h.next.Handle(ctx, record)
	}
	return nil
}

func (h *sentrySlogHandler) capture(record slog.Record) {
	extra := map[string]any{}
	var errs []error

	add := func(key string, v slog.Value) {
		v = v.Resolve()
		if err, ok := v.Any().(error); ok {
			errs = append(errs, err)
		}
		extra[key] = v.String()
	}
	// h.attrs keys are already group-prefixed in WithAttrs
	for _, a := range h.attrs {
		add(a.Key, a.Value)
	}
	record.Attrs(func(a slog.Attr) bool {
		add(h.prefixed(a.Key), a.Value)
		return true
	})

	event := sentry.NewEvent()
	event.Level = sentryLevel(record.Level)
	event.Message = record.Message
	event.Timestamp = record.Time
	event.Logger = "slog"
	event.Contexts["log"] = extra
	if component, ok := extra["component"].(string); ok {
		event.Tags = map[string]string{"component": component}
	}
	// Go error types (e.g. *errors.errorString) are rarely meaningful, so the log
	// message is used as the issue title and the error text as the subtitle.
	// Always attaching an exception gives every event a stacktrace.
	exception := sentry.Exception{
		Type:       record.Message,
		Stacktrace: callerStacktrace(),
		Mechanism:  &sentry.Mechanism{Type: "slog", Handled: ptr(true)},
	}
	if len(errs) > 0 {
		exception.Value = errs[0].Error()
		exception.Module = fmt.Sprintf("%T", errs[0])
	}
	event.Exception = []sentry.Exception{exception}

	sentry.CaptureEvent(event)
}

// callerStacktrace returns the current stacktrace without the frames of
// this handler and log/slog, so Sentry points at the code that logged.
func callerStacktrace() *sentry.Stacktrace {
	st := sentry.NewStacktrace()
	if st == nil {
		return nil
	}
	// frames are ordered oldest to newest; trim internal frames from the end
	frames := st.Frames
	for len(frames) > 0 {
		f := frames[len(frames)-1]
		if f.Module == "log/slog" || strings.Contains(f.Function, "sentrySlogHandler") || f.Function == "callerStacktrace" {
			frames = frames[:len(frames)-1]
			continue
		}
		break
	}
	st.Frames = frames
	return st
}

func ptr[T any](v T) *T {
	return &v
}

func (h *sentrySlogHandler) prefixed(key string) string {
	if h.group == "" {
		return key
	}
	return h.group + "." + key
}

func (h *sentrySlogHandler) WithAttrs(attrs []slog.Attr) slog.Handler {
	clone := *h
	clone.next = h.next.WithAttrs(attrs)
	clone.attrs = make([]slog.Attr, 0, len(h.attrs)+len(attrs))
	clone.attrs = append(clone.attrs, h.attrs...)
	for _, a := range attrs {
		a.Key = h.prefixed(a.Key)
		clone.attrs = append(clone.attrs, a)
	}
	return &clone
}

func (h *sentrySlogHandler) WithGroup(name string) slog.Handler {
	clone := *h
	clone.next = h.next.WithGroup(name)
	clone.group = h.prefixed(name)
	return &clone
}

func sentryLevel(level slog.Level) sentry.Level {
	switch {
	case level >= slog.LevelError:
		return sentry.LevelError
	case level >= slog.LevelWarn:
		return sentry.LevelWarning
	case level >= slog.LevelInfo:
		return sentry.LevelInfo
	default:
		return sentry.LevelDebug
	}
}
