//go:build !linux

package health

func discoverServices([]string) []string       { return nil }
func serviceStates([]string) ([]Service, bool) { return nil, false }
func containers() ([]Container, bool)          { return nil, false }
func readProcs() map[int]procStat              { return nil }
func pageSize() uint64                         { return 4096 }
func uptimeSec() int64                         { return 0 }

const clkTck = 100
