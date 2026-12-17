//go:build linux

package collect

import (
	"os"
	"syscall"
	"time"
)

// mountsRefresh : la liste des partitions change rarement, on la relit chaque minute.
const mountsRefresh = time.Minute

// Collector lit /proc et statfs ; garde les derniers relevés CPU et réseau pour les deltas.
type Collector struct {
	prev    cpuTimes
	hasPrev bool

	prevNet   netCounters
	prevNetAt time.Time

	mounts   []Mount
	mountsAt time.Time
}

func NewCollector() *Collector { return &Collector{} }

// Supported indique si la collecte est réelle sur cet OS.
func Supported() bool { return true }

// Sample renvoie les valeurs instantanées disponibles (les erreurs partielles sont ignorées).
func (c *Collector) Sample() map[string]float64 {
	out := map[string]float64{}
	now := time.Now()

	if b, err := os.ReadFile("/proc/stat"); err == nil {
		if cur, err := parseCPUStat(string(b)); err == nil {
			if c.hasPrev {
				if v, ok := cpuUsagePct(c.prev, cur); ok {
					out["cpu.usage_pct"] = v
				}
				if v, ok := cpuIowaitPct(c.prev, cur); ok {
					out["cpu.iowait_pct"] = v
				}
			}
			c.prev, c.hasPrev = cur, true
		}
	}
	if b, err := os.ReadFile("/proc/meminfo"); err == nil {
		if total, avail, err := parseMeminfo(string(b)); err == nil {
			if avail > total {
				avail = total
			}
			used := total - avail
			out["mem.used_bytes"] = float64(used)
			out["mem.used_pct"] = float64(used) / float64(total) * 100
		}
		if v, ok := parseSwap(string(b)); ok {
			out["swap.used_pct"] = v
		}
	}
	if u, ok := statDisk("/"); ok {
		out["disk.used_pct"] = u.UsedPct
		out["disk.used_bytes"] = float64(u.UsedBytes)
		out["disk.total_bytes"] = float64(u.TotalBytes)
	}
	c.sampleAllDisks(now, out)
	if b, err := os.ReadFile("/proc/loadavg"); err == nil {
		if v, err := parseLoad1(string(b)); err == nil {
			out["load.1m"] = v
		}
	}
	if b, err := os.ReadFile("/proc/net/dev"); err == nil {
		if cur, err := parseNetDev(string(b)); err == nil {
			if !c.prevNetAt.IsZero() && cur.rx >= c.prevNet.rx && cur.tx >= c.prevNet.tx {
				if dt := now.Sub(c.prevNetAt).Seconds(); dt > 0 {
					out["net.rx_bytes_per_sec"] = float64(cur.rx-c.prevNet.rx) / dt
					out["net.tx_bytes_per_sec"] = float64(cur.tx-c.prevNet.tx) / dt
				}
			}
			c.prevNet, c.prevNetAt = cur, now
		}
	}
	return out
}

// sampleAllDisks : partition la plus pleine (espace et inodes), toutes partitions réelles confondues.
func (c *Collector) sampleAllDisks(now time.Time, out map[string]float64) {
	if c.mountsAt.IsZero() || now.Sub(c.mountsAt) >= mountsRefresh {
		if b, err := os.ReadFile("/proc/self/mounts"); err == nil {
			c.mounts = ParseMounts(string(b))
		}
		c.mountsAt = now
	}
	var maxUsed, maxInodes float64
	any := false
	for _, m := range c.mounts {
		u, ok := statDisk(m.Path)
		if !ok {
			continue
		}
		any = true
		if u.UsedPct > maxUsed {
			maxUsed = u.UsedPct
		}
		if u.InodesPct > maxInodes {
			maxInodes = u.InodesPct
		}
	}
	if any {
		out["disk.max_used_pct"] = maxUsed
		out["disk.max_inodes_pct"] = maxInodes
	}
}

func statDisk(path string) (DiskUsage, bool) {
	var st syscall.Statfs_t
	if err := syscall.Statfs(path, &st); err != nil {
		return DiskUsage{}, false
	}
	bsize := uint64(st.Bsize)
	if bsize == 0 {
		bsize = 1
	}
	used := uint64(st.Blocks) - uint64(st.Bfree)
	denom := used + uint64(st.Bavail)
	u := DiskUsage{UsedBytes: used * bsize, TotalBytes: denom * bsize}
	if denom > 0 {
		u.UsedPct = float64(used) / float64(denom) * 100
	}
	if st.Files > 0 && uint64(st.Ffree) <= uint64(st.Files) {
		u.InodesPct = float64(uint64(st.Files)-uint64(st.Ffree)) / float64(st.Files) * 100
	}
	return u, true
}

// StatDisk expose statDisk pour le rapport de santé (détail par partition).
func StatDisk(path string) (DiskUsage, bool) { return statDisk(path) }
