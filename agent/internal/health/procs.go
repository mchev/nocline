package health

import (
	"sort"
	"strconv"
	"strings"
)

// procStat : temps CPU cumulé (ticks) et mémoire résidente d'un processus.
type procStat struct {
	name  string
	ticks uint64
	rss   uint64 // pages
}

// parseProcStat lit /proc/<pid>/stat ; le nom (comm) peut contenir espaces et parenthèses.
func parseProcStat(data string) (procStat, bool) {
	open := strings.IndexByte(data, '(')
	close := strings.LastIndexByte(data, ')')
	if open < 0 || close < open {
		return procStat{}, false
	}
	f := strings.Fields(data[close+1:])
	// après « ) » : state(0) … utime(11) stime(12) … rss(21)
	if len(f) < 22 {
		return procStat{}, false
	}
	ut, err1 := strconv.ParseUint(f[11], 10, 64)
	st, err2 := strconv.ParseUint(f[12], 10, 64)
	rss, err3 := strconv.ParseUint(f[21], 10, 64)
	if err1 != nil || err2 != nil || err3 != nil {
		return procStat{}, false
	}
	return procStat{name: data[open+1 : close], ticks: ut + st, rss: rss}, true
}

// topFromSamples : 5 plus gros consommateurs CPU (delta entre deux relevés) et mémoire.
func topFromSamples(before, after map[int]procStat, elapsedSec float64, ticksPerSec, pageSize uint64) (cpu, mem []Process) {
	if elapsedSec <= 0 {
		elapsedSec = 1
	}
	var all []Process
	for pid, a := range after {
		p := Process{PID: pid, Name: a.name, MemBytes: a.rss * pageSize}
		if b, ok := before[pid]; ok && a.ticks >= b.ticks {
			p.CPUPct = float64(a.ticks-b.ticks) / float64(ticksPerSec) / elapsedSec * 100
		}
		all = append(all, p)
	}
	sort.Slice(all, func(i, j int) bool { return all[i].CPUPct > all[j].CPUPct })
	for _, p := range all {
		if len(cpu) == 5 || p.CPUPct < 0.5 {
			break
		}
		p.CPUPct = float64(int(p.CPUPct*10)) / 10
		cpu = append(cpu, p)
	}
	sort.Slice(all, func(i, j int) bool { return all[i].MemBytes > all[j].MemBytes })
	for _, p := range all {
		if len(mem) == 5 {
			break
		}
		p.CPUPct = float64(int(p.CPUPct*10)) / 10
		mem = append(mem, p)
	}
	return cpu, mem
}
