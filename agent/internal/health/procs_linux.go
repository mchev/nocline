//go:build linux

package health

import (
	"os"
	"strconv"
)

// clkTck : USER_HZ du noyau, 100 sur toutes les architectures Linux courantes.
const clkTck = 100

func readProcs() map[int]procStat {
	entries, err := os.ReadDir("/proc")
	if err != nil {
		return nil
	}
	out := make(map[int]procStat, len(entries))
	for _, e := range entries {
		pid, err := strconv.Atoi(e.Name())
		if err != nil {
			continue
		}
		b, err := os.ReadFile("/proc/" + e.Name() + "/stat")
		if err != nil {
			continue
		}
		if s, ok := parseProcStat(string(b)); ok {
			out[pid] = s
		}
	}
	return out
}

func pageSize() uint64 { return uint64(os.Getpagesize()) }
