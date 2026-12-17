package health

import (
	"reflect"
	"testing"
	"time"
)

func TestMatchKnownServices(t *testing.T) {
	unitFiles := `nginx.service                 enabled enabled
php8.3-fpm.service            enabled enabled
postgresql@.service           enabled enabled
postgresql@16-main.service    enabled enabled
snapd.service                 enabled enabled
myapp-worker.service          enabled enabled
`
	got := matchKnown(unitFiles, []string{"myapp-worker", "gone.service"})
	want := []string{"gone", "myapp-worker", "nginx", "php8.3-fpm", "postgresql@16-main"}
	if !reflect.DeepEqual(got, want) {
		t.Fatalf("got %v want %v", got, want)
	}
}

func TestParseShow(t *testing.T) {
	out := "Id=nginx.service\nActiveState=active\nSubState=running\nLoadState=loaded\n\nId=gone.service\nActiveState=inactive\nSubState=dead\nLoadState=not-found\n\nId=php8.3-fpm.service\nActiveState=failed\nSubState=failed\nLoadState=loaded\n" +
		"\nId=laravel-schedule.service\nActiveState=inactive\nSubState=dead\nLoadState=loaded\nType=oneshot\nResult=success\n" +
		"\nId=backup.service\nActiveState=inactive\nSubState=dead\nLoadState=loaded\nType=oneshot\nResult=exit-code\n"
	got := parseShow(out)
	want := []Service{
		{Name: "nginx", State: "active", Sub: "running"},
		{Name: "php8.3-fpm", State: "failed", Sub: "failed"},
		{Name: "laravel-schedule", State: "active", Sub: "exited"},
		{Name: "backup", State: "inactive", Sub: "dead"},
	}
	if !reflect.DeepEqual(got, want) {
		t.Fatalf("got %+v", got)
	}
}

func TestParseContainersKeepsComposeAndLabelled(t *testing.T) {
	body := []byte(`[
 {"Names":["/shop-db-1"],"Image":"mysql:8","State":"running","Status":"Up 3 hours (healthy)","Labels":{"com.docker.compose.project":"shop"}},
 {"Names":["/shop-web-1"],"Image":"nginx","State":"running","Status":"Up 1 minute (unhealthy)","Labels":{"com.docker.compose.project":"shop"}},
 {"Names":["/ci-job"],"Image":"node","State":"exited","Status":"Exited (0)","Labels":{}},
 {"Names":["/manual"],"Image":"redis","State":"exited","Status":"Exited (1)","Labels":{"nocline.monitor":"true"}},
 {"Names":["/skip-me"],"Image":"x","State":"running","Status":"Up","Labels":{"com.docker.compose.project":"p","nocline.monitor":"false"}}
]`)
	got, err := parseContainers(body)
	if err != nil {
		t.Fatal(err)
	}
	want := []Container{
		{Name: "manual", State: "exited", Image: "redis"},
		{Name: "shop-db-1", State: "running", Health: "healthy", Image: "mysql:8"},
		{Name: "shop-web-1", State: "running", Health: "unhealthy", Image: "nginx"},
	}
	if !reflect.DeepEqual(got, want) {
		t.Fatalf("got %+v", got)
	}
}

func TestParseProcStatWithTrickyName(t *testing.T) {
	line := "1234 (php-fpm: pool (www)) S 1 1 1 0 -1 4194560 100 0 0 0 250 50 0 0 20 0 1 0 100 123456 2048 18446744073709551615"
	s, ok := parseProcStat(line)
	if !ok || s.name != "php-fpm: pool (www)" || s.ticks != 300 || s.rss != 2048 {
		t.Fatalf("got %+v %v", s, ok)
	}
}

func TestTopFromSamples(t *testing.T) {
	before := map[int]procStat{1: {name: "a", ticks: 100, rss: 10}, 2: {name: "b", ticks: 100, rss: 500}}
	after := map[int]procStat{1: {name: "a", ticks: 600, rss: 10}, 2: {name: "b", ticks: 110, rss: 500}, 3: {name: "new", ticks: 50, rss: 1}}
	cpu, mem := topFromSamples(before, after, 5, 100, 4096)
	if len(cpu) != 2 || cpu[0].Name != "a" || cpu[0].CPUPct != 100 || cpu[1].CPUPct != 2 {
		t.Fatalf("cpu %+v", cpu)
	}
	if mem[0].Name != "b" || mem[0].MemBytes != 500*4096 {
		t.Fatalf("mem %+v", mem)
	}
}

func TestObserveSampleCapturesOnlyDuringSpikes(t *testing.T) {
	c := &Collector{}
	c.ObserveSample(nowT(0), map[string]float64{"cpu.usage_pct": 20})
	if c.pending != nil {
		t.Fatal("no capture below threshold")
	}
}

func nowT(sec int) time.Time { return time.Unix(1_700_000_000+int64(sec), 0) }
