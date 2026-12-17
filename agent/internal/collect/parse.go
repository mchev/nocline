package collect

import (
	"bufio"
	"errors"
	"strconv"
	"strings"
)

// cpuTimes : total, idle (idle+iowait) et iowait en jiffies depuis la ligne « cpu » de /proc/stat.
type cpuTimes struct{ total, idle, iowait uint64 }

func parseCPUStat(data string) (cpuTimes, error) {
	for _, line := range strings.Split(data, "\n") {
		f := strings.Fields(line)
		if len(f) < 5 || f[0] != "cpu" {
			continue
		}
		var t cpuTimes
		for i, s := range f[1:] {
			if i >= 8 { // guest déjà inclus dans user/nice
				break
			}
			n, err := strconv.ParseUint(s, 10, 64)
			if err != nil {
				return cpuTimes{}, err
			}
			t.total += n
			if i == 3 || i == 4 {
				t.idle += n
			}
			if i == 4 {
				t.iowait = n
			}
		}
		return t, nil
	}
	return cpuTimes{}, errors.New("collect: ligne cpu absente")
}

// cpuUsagePct calcule l'usage entre deux relevés ; ok=false si pas de delta.
func cpuUsagePct(prev, cur cpuTimes) (float64, bool) {
	if cur.total <= prev.total || cur.idle < prev.idle {
		return 0, false
	}
	dt := float64(cur.total - prev.total)
	di := float64(cur.idle - prev.idle)
	return clampPct((dt - di) / dt * 100), true
}

// cpuIowaitPct : part du temps passé à attendre le disque entre deux relevés.
func cpuIowaitPct(prev, cur cpuTimes) (float64, bool) {
	if cur.total <= prev.total || cur.iowait < prev.iowait {
		return 0, false
	}
	return clampPct(float64(cur.iowait-prev.iowait) / float64(cur.total-prev.total) * 100), true
}

// parseSwap renvoie le swap utilisé en % ; ok=false si aucun swap n'est configuré.
func parseSwap(data string) (float64, bool) {
	var total, free uint64
	var gotT, gotF bool
	for _, line := range strings.Split(data, "\n") {
		f := strings.Fields(line)
		if len(f) < 2 {
			continue
		}
		n, err := strconv.ParseUint(f[1], 10, 64)
		if err != nil {
			continue
		}
		switch f[0] {
		case "SwapTotal:":
			total, gotT = n, true
		case "SwapFree:":
			free, gotF = n, true
		}
	}
	if !gotT || !gotF || total == 0 || free > total {
		return 0, false
	}
	return float64(total-free) / float64(total) * 100, true
}

// netCounters : octets reçus / émis cumulés sur les interfaces physiques ou VPN.
type netCounters struct{ rx, tx uint64 }

// virtualIface : interfaces internes (conteneurs, ponts) exclues pour ne pas compter deux fois le trafic.
func virtualIface(name string) bool {
	if name == "lo" {
		return true
	}
	for _, p := range []string{"docker", "veth", "br-", "virbr", "cni", "flannel", "cali", "vxlan", "kube"} {
		if strings.HasPrefix(name, p) {
			return true
		}
	}
	return false
}

func parseNetDev(data string) (netCounters, error) {
	var c netCounters
	found := false
	for _, line := range strings.Split(data, "\n") {
		name, rest, ok := strings.Cut(line, ":")
		if !ok {
			continue
		}
		name = strings.TrimSpace(name)
		f := strings.Fields(rest)
		if len(f) < 9 || virtualIface(name) {
			continue
		}
		rx, err1 := strconv.ParseUint(f[0], 10, 64)
		tx, err2 := strconv.ParseUint(f[8], 10, 64)
		if err1 != nil || err2 != nil {
			continue
		}
		c.rx += rx
		c.tx += tx
		found = true
	}
	if !found {
		return c, errors.New("collect: aucune interface réseau")
	}
	return c, nil
}

func parseMeminfo(data string) (total, available uint64, err error) {
	sc := bufio.NewScanner(strings.NewReader(data))
	var gotT, gotA bool
	for sc.Scan() {
		f := strings.Fields(sc.Text())
		if len(f) < 2 {
			continue
		}
		n, perr := strconv.ParseUint(f[1], 10, 64)
		if perr != nil {
			continue
		}
		switch f[0] {
		case "MemTotal:":
			total, gotT = n*1024, true
		case "MemAvailable:":
			available, gotA = n*1024, true
		}
	}
	if !gotT || !gotA || total == 0 {
		return 0, 0, errors.New("collect: MemTotal/MemAvailable absents")
	}
	return total, available, nil
}

func parseLoad1(data string) (float64, error) {
	f := strings.Fields(data)
	if len(f) < 1 {
		return 0, errors.New("collect: loadavg vide")
	}
	return strconv.ParseFloat(f[0], 64)
}

func clampPct(v float64) float64 {
	if v < 0 {
		return 0
	}
	if v > 100 {
		return 100
	}
	return v
}
