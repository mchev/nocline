package health

import (
	"os"
	"runtime"
	"time"

	"github.com/nocline/nocline/agent/internal/collect"
)

const (
	discoverEvery = time.Hour
	// Seuils déclenchant une capture « top » (valeur instantanée sur 5 s).
	topCPUPct = 85
	topMemPct = 92
	// Une capture au plus par minute : lire /proc/<pid>/stat a un coût, on le réserve aux pics.
	topEvery = time.Minute
)

// Collector assemble le rapport de santé. Non concurrent : appelé depuis la boucle de collecte.
type Collector struct {
	Services      bool
	ExtraServices []string
	Docker        bool

	units      []string
	discovered time.Time

	pending   map[int]procStat
	pendingAt time.Time
	pendingBy string
	lastTop   time.Time
	top       *TopSnapshot
}

// ObserveSample est appelé à chaque relevé (5 s) : capture le top des processus pendant un pic.
// Deux relevés successifs sont nécessaires pour mesurer le CPU par processus.
func (c *Collector) ObserveSample(now time.Time, sample map[string]float64) {
	if c.pending != nil {
		after := readProcs()
		cpu, mem := topFromSamples(c.pending, after, now.Sub(c.pendingAt).Seconds(), clkTck, pageSize())
		c.top = &TopSnapshot{At: now.UTC().Format(time.RFC3339), Reason: c.pendingBy, CPU: cpu, Mem: mem}
		c.pending = nil
		c.lastTop = now
		return
	}
	if !c.lastTop.IsZero() && now.Sub(c.lastTop) < topEvery {
		return
	}
	reason := ""
	switch {
	case sample["cpu.usage_pct"] >= topCPUPct:
		reason = "cpu"
	case sample["mem.used_pct"] >= topMemPct:
		reason = "mem"
	}
	if reason == "" {
		return
	}
	if procs := readProcs(); procs != nil {
		c.pending, c.pendingAt, c.pendingBy = procs, now, reason
	}
}

// TakeTop renvoie la dernière capture non encore envoyée.
func (c *Collector) TakeTop() *TopSnapshot {
	t := c.top
	c.top = nil
	return t
}

// Report : état des services, conteneurs et disques (appelé ~1×/min).
func (c *Collector) Report(now time.Time) Report {
	r := Report{CPUCores: runtime.NumCPU(), UptimeSec: uptimeSec(), Disks: disks()}
	if c.Services {
		if c.discovered.IsZero() || now.Sub(c.discovered) >= discoverEvery {
			c.units = discoverServices(c.ExtraServices)
			c.discovered = now
		}
		if states, ok := serviceStates(c.units); ok {
			r.Services = &states
		}
	}
	if c.Docker {
		if list, ok := containers(); ok {
			r.Containers = &list
		}
	}
	return r
}

func disks() []Disk {
	b, err := os.ReadFile("/proc/self/mounts")
	if err != nil {
		return nil
	}
	var out []Disk
	for _, m := range collect.ParseMounts(string(b)) {
		u, ok := collect.StatDisk(m.Path)
		if !ok || u.TotalBytes == 0 {
			continue
		}
		out = append(out, Disk{
			Mount:      m.Path,
			FSType:     m.FSType,
			UsedPct:    float64(int(u.UsedPct*10)) / 10,
			UsedBytes:  u.UsedBytes,
			TotalBytes: u.TotalBytes,
			InodesPct:  float64(int(u.InodesPct*10)) / 10,
		})
	}
	return out
}
