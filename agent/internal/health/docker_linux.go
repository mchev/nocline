//go:build linux

package health

import (
	"context"
	"io"
	"net"
	"net/http"
	"os"
	"time"
)

const dockerSocket = "/var/run/docker.sock"

// containers interroge l'API Docker en lecture seule via le socket local ; ok=false si Docker est absent.
func containers() ([]Container, bool) {
	if _, err := os.Stat(dockerSocket); err != nil {
		return nil, false
	}
	client := &http.Client{
		Timeout: 3 * time.Second,
		Transport: &http.Transport{
			DialContext: func(ctx context.Context, _, _ string) (net.Conn, error) {
				var d net.Dialer
				return d.DialContext(ctx, "unix", dockerSocket)
			},
		},
	}
	resp, err := client.Get("http://docker/containers/json?all=1")
	if err != nil {
		return nil, false
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return nil, false
	}
	body, err := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	if err != nil {
		return nil, false
	}
	list, err := parseContainers(body)
	return list, err == nil
}
