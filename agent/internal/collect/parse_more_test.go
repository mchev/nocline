package collect

import (
	"math"
	"testing"
)

func TestCPUIowait(t *testing.T) {
	prev, _ := parseCPUStat("cpu  100 0 100 700 100 0 0 0 0 0\n")
	cur, _ := parseCPUStat("cpu  150 0 150 750 150 0 0 0 0 0\n")
	v, ok := cpuIowaitPct(prev, cur)
	if !ok || math.Abs(v-25) > 0.01 {
		t.Fatalf("iowait = %v %v, want 25", v, ok)
	}
}

func TestParseSwap(t *testing.T) {
	if v, ok := parseSwap("SwapTotal: 1000 kB\nSwapFree: 250 kB\n"); !ok || v != 75 {
		t.Fatalf("swap = %v %v", v, ok)
	}
	if _, ok := parseSwap("SwapTotal: 0 kB\nSwapFree: 0 kB\n"); ok {
		t.Fatal("no swap must be reported as absent")
	}
}

func TestParseNetDevSkipsVirtualInterfaces(t *testing.T) {
	data := `Inter-|   Receive                                                |  Transmit
 face |bytes    packets errs drop fifo frame compressed multicast|bytes    packets errs drop fifo colls carrier compressed
    lo: 9999 1 0 0 0 0 0 0 9999 1 0 0 0 0 0 0
  eth0: 1000 1 0 0 0 0 0 0 2000 1 0 0 0 0 0 0
docker0: 5000 1 0 0 0 0 0 0 5000 1 0 0 0 0 0 0
vethab12: 7000 1 0 0 0 0 0 0 7000 1 0 0 0 0 0 0
   wg0: 10 1 0 0 0 0 0 0 20 1 0 0 0 0 0 0
`
	c, err := parseNetDev(data)
	if err != nil || c.rx != 1010 || c.tx != 2020 {
		t.Fatalf("net = %+v %v", c, err)
	}
}

func TestParseMountsKeepsRealDisksOnce(t *testing.T) {
	data := `/dev/sda1 / ext4 rw 0 0
proc /proc proc rw 0 0
tmpfs /run tmpfs rw 0 0
/dev/sdb1 /srv/my\040data xfs rw 0 0
/dev/sda1 /var/lib/bind ext4 rw 0 0
overlay /var/lib/docker/overlay2/x/merged overlay rw 0 0
/dev/loop0 /snap/core/1 squashfs ro 0 0
`
	m := ParseMounts(data)
	if len(m) != 2 || m[0].Path != "/" || m[1].Path != "/srv/my data" {
		t.Fatalf("mounts = %+v", m)
	}
}
