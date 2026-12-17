package probe

import (
	"context"
	"crypto/tls"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"strconv"
	"strings"
	"time"
)

const (
	maxBodyBytes = 1 << 20
	maxErrLen    = 300
	defaultTO    = 10 * time.Second
)

func timeoutOf(c Check) time.Duration {
	if c.TimeoutSec <= 0 {
		return defaultTO
	}
	return time.Duration(c.TimeoutSec) * time.Second
}

func truncErr(s string) string {
	if len(s) > maxErrLen {
		s = strings.ToValidUTF8(s[:maxErrLen], "")
	}
	return s
}

func finish(c Check, start time.Time, err error, meta map[string]any) Result {
	r := Result{CheckID: c.ID, LatencyMS: time.Since(start).Milliseconds(), Metadata: meta}
	if err == nil {
		r.OK = true
	} else {
		s := truncErr(err.Error())
		r.Error = &s
	}
	return r
}

// Execute exécute un check selon son type.
func Execute(ctx context.Context, c Check) Result {
	switch c.Type {
	case "http":
		return execHTTP(ctx, c)
	case "tcp":
		return execTCP(ctx, c)
	case "dns":
		return execDNS(ctx, c)
	case "icmp":
		return execICMP(ctx, c)
	}
	return finish(c, time.Now(), fmt.Errorf("type de check non supporté: %s", c.Type), nil)
}

func execHTTP(ctx context.Context, c Check) Result {
	start := time.Now()
	ctx, cancel := context.WithTimeout(ctx, timeoutOf(c))
	defer cancel()
	cfg := c.Config
	method := strings.ToUpper(cfg.Method)
	if method == "" {
		method = http.MethodGet
	}
	var reqBody io.Reader
	if cfg.Body != "" {
		reqBody = strings.NewReader(cfg.Body)
	}
	req, err := http.NewRequestWithContext(ctx, method, c.Target, reqBody)
	if err != nil {
		return finish(c, start, err, nil)
	}
	req.Header.Set("User-Agent", "nocline-probe/1")
	if cfg.Body != "" {
		req.Header.Set("Content-Type", "application/json")
	}
	for k, v := range cfg.Headers {
		req.Header.Set(k, v)
	}
	switch {
	case cfg.BearerToken != "":
		req.Header.Set("Authorization", "Bearer "+cfg.BearerToken)
	case cfg.BasicUser != "":
		req.SetBasicAuth(cfg.BasicUser, cfg.BasicPass)
	}
	client := &http.Client{
		Transport: &http.Transport{
			Proxy:             nil,
			DisableKeepAlives: true,
			// InsecureTLS : choix explicite de l'opérateur (certificat auto-signé interne).
			TLSClientConfig: &tls.Config{MinVersion: tls.VersionTLS12, InsecureSkipVerify: cfg.InsecureTLS}, //nolint:gosec
		},
		CheckRedirect: func(_ *http.Request, via []*http.Request) error {
			if !cfg.FollowRedirects || len(via) >= 5 {
				return http.ErrUseLastResponse
			}
			return nil
		},
	}
	resp, err := client.Do(req)
	if err != nil {
		return finish(c, start, err, nil)
	}
	defer resp.Body.Close()
	meta := map[string]any{"http_status": resp.StatusCode}
	if resp.TLS != nil && len(resp.TLS.PeerCertificates) > 0 {
		days := int(time.Until(resp.TLS.PeerCertificates[0].NotAfter).Hours() / 24)
		meta["ssl_days_remaining"] = days
	}
	var body []byte
	if cfg.Keyword != "" || cfg.JSONPath != "" {
		body, err = io.ReadAll(io.LimitReader(resp.Body, maxBodyBytes))
		if err != nil {
			return finish(c, start, err, meta)
		}
	}
	elapsed := time.Since(start)
	r := finish(c, start, httpFailure(cfg, resp.StatusCode, body), meta)
	r.LatencyMS = elapsed.Milliseconds()
	return r
}

// httpFailure reproduit HttpCheckOptions::failureFor (hub) : statut, mot-clé, assertion JSON.
func httpFailure(cfg CheckConfig, status int, body []byte) error {
	okStatus := status < 400
	if cfg.ExpectedStatus != 0 {
		okStatus = status == cfg.ExpectedStatus
	}
	if !okStatus {
		return fmt.Errorf("HTTP %d", status)
	}
	if cfg.Keyword != "" {
		found := strings.Contains(string(body), cfg.Keyword)
		if cfg.KeywordAbsent && found {
			return fmt.Errorf("Unwanted keyword found")
		}
		if !cfg.KeywordAbsent && !found {
			return fmt.Errorf("Keyword not found")
		}
	}
	if cfg.JSONPath != "" {
		return jsonFailure(cfg.JSONPath, cfg.JSONExpected, body)
	}
	return nil
}

func jsonFailure(path string, expected *string, body []byte) error {
	var doc any
	if err := json.Unmarshal(body, &doc); err != nil {
		return fmt.Errorf("Response is not JSON")
	}
	cur := doc
	for _, seg := range strings.Split(path, ".") {
		switch node := cur.(type) {
		case map[string]any:
			v, ok := node[seg]
			if !ok {
				return fmt.Errorf("JSON path %s not found", path)
			}
			cur = v
		case []any:
			i, err := strconv.Atoi(seg)
			if err != nil || i < 0 || i >= len(node) {
				return fmt.Errorf("JSON path %s not found", path)
			}
			cur = node[i]
		default:
			return fmt.Errorf("JSON path %s not found", path)
		}
	}
	if expected == nil {
		return nil
	}
	var actual string
	switch v := cur.(type) {
	case nil:
		actual = "null"
	case bool:
		actual = strconv.FormatBool(v)
	case string:
		actual = v
	case float64:
		actual = strconv.FormatFloat(v, 'f', -1, 64)
	default:
		b, _ := json.Marshal(v)
		actual = string(b)
	}
	if actual != *expected {
		return fmt.Errorf("JSON %s = %s, expected %s", path, actual, *expected)
	}
	return nil
}

func execTCP(ctx context.Context, c Check) Result {
	start := time.Now()
	d := net.Dialer{Timeout: timeoutOf(c)}
	conn, err := d.DialContext(ctx, "tcp", c.Target)
	lat := time.Since(start)
	if err == nil {
		conn.Close()
	}
	r := finish(c, start, err, nil)
	r.LatencyMS = lat.Milliseconds()
	return r
}

func execDNS(ctx context.Context, c Check) Result {
	start := time.Now()
	ctx, cancel := context.WithTimeout(ctx, timeoutOf(c))
	defer cancel()
	addrs, err := net.DefaultResolver.LookupHost(ctx, c.Target)
	if err == nil && len(addrs) == 0 {
		err = fmt.Errorf("no addresses for %s", c.Target)
	}
	return finish(c, start, err, nil)
}
