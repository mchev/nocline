//go:build linux

package health

import (
	"context"
	"os"
	"os/exec"
	"time"
)

func hasSystemd() bool {
	_, err := os.Stat("/run/systemd/system")
	return err == nil
}

// discoverServices : unités activées correspondant aux services connus (appelé ~1×/h).
func discoverServices(extra []string) []string {
	if !hasSystemd() {
		return nil
	}
	ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()
	out, err := exec.CommandContext(ctx, "systemctl", "list-unit-files", "--type=service", "--state=enabled", "--no-legend", "--no-pager").Output()
	if err != nil {
		return nil
	}
	return matchKnown(string(out), extra)
}

// serviceStates : un seul appel systemctl pour toutes les unités.
func serviceStates(units []string) ([]Service, bool) {
	if len(units) == 0 || !hasSystemd() {
		return nil, false
	}
	args := []string{"show", "--no-pager", "-p", "Id", "-p", "ActiveState", "-p", "SubState", "-p", "LoadState", "-p", "Type", "-p", "Result"}
	for _, u := range units {
		args = append(args, u+".service")
	}
	ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()
	out, err := exec.CommandContext(ctx, "systemctl", args...).Output()
	if err != nil {
		return nil, false
	}
	return parseShow(string(out)), true
}
