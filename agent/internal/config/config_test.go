package config

import (
	"os"
	"path/filepath"
	"reflect"
	"testing"
)

func TestRoundTrip(t *testing.T) {
	path := filepath.Join(t.TempDir(), "sub", "config.yaml")
	in := Config{HubURL: "https://ops.example.com", Role: "host", Token: "tok-en", IntervalSec: 15, AutoUpdate: true, StackProbe: true, HealthProbe: true, Services: []string{"myapp-worker"}}
	if err := Save(path, in); err != nil {
		t.Fatal(err)
	}
	st, err := os.Stat(path)
	if err != nil {
		t.Fatal(err)
	}
	if st.Mode().Perm() != 0o600 {
		t.Fatalf("perm = %o", st.Mode().Perm())
	}
	out, err := Load(path)
	if err != nil {
		t.Fatal(err)
	}
	if !reflect.DeepEqual(out, in) {
		t.Fatalf("got %+v want %+v", out, in)
	}
}

func TestParseDefaultsAndComments(t *testing.T) {
	c, err := Parse([]byte("# c\nhub_url: https://x # inline\nrole: host\ntoken: 'abc'\nmetrics: [cpu, memory]\n"))
	if err != nil {
		t.Fatal(err)
	}
	if c.HubURL != "https://x" || c.Token != "abc" || c.IntervalSec != 30 {
		t.Fatalf("%+v", c)
	}
	if err := c.Validate(); err != nil {
		t.Fatal(err)
	}
}

func TestValidate(t *testing.T) {
	if err := (Config{HubURL: "h", Token: "t", Role: "probe", IntervalSec: 15}).Validate(); err != nil {
		t.Fatal(err)
	}
	if (Config{HubURL: "h", Token: "t", Role: "x", IntervalSec: 30}).Validate() == nil {
		t.Fatal("unknown role should fail")
	}
	if (Config{Role: "host", IntervalSec: 30}).Validate() == nil {
		t.Fatal("missing hub/token should fail")
	}
}

func TestParseStackProbe(t *testing.T) {
	c, err := Parse([]byte("hub_url: https://x\nrole: host\ntoken: a\n"))
	if err != nil || !c.StackProbe {
		t.Fatalf("default %+v err=%v", c, err)
	}
	c, err = Parse([]byte("hub_url: https://x\nrole: host\ntoken: a\nstack_probe: false\n"))
	if err != nil || c.StackProbe {
		t.Fatalf("%+v", c)
	}
}

func TestParseAutoUpdate(t *testing.T) {
	c, err := Parse([]byte("hub_url: https://x\nrole: host\ntoken: a\n"))
	if err != nil || !c.AutoUpdate {
		t.Fatalf("default %+v err=%v", c, err)
	}
	c, err = Parse([]byte("hub_url: https://x\nrole: host\ntoken: a\nauto_update: false\n"))
	if err != nil || c.AutoUpdate {
		t.Fatalf("%+v", c)
	}
}

func TestProbeConfig(t *testing.T) {
	c, err := Parse([]byte("hub_url: https://x\nrole: probe\ntoken: t\ncapabilities: [http, icmp]\n"))
	if err != nil || c.IntervalSec != 15 || !reflect.DeepEqual(c.Capabilities, []string{"http", "icmp"}) {
		t.Fatalf("%+v %v", c, err)
	}
	c, _ = Parse([]byte("role: probe\ncapabilities:\n  - tcp\n  - dns\ninterval_sec: 20\n"))
	if c.IntervalSec != 20 || !reflect.DeepEqual(c.Capabilities, []string{"tcp", "dns"}) {
		t.Fatalf("%+v", c)
	}
	if err := c.Validate(); err == nil {
		t.Fatal("hub/token missing")
	}
}

func TestParseHealthProbe(t *testing.T) {
	c, err := Parse([]byte("hub_url: https://x\nrole: host\ntoken: a\n"))
	if err != nil || !c.HealthProbe || c.Services != nil {
		t.Fatalf("default %+v err=%v", c, err)
	}
	c, _ = Parse([]byte("health_probe: false\nservices:\n  - myapp-worker\n  - 'queue'\nrole: host\n"))
	if c.HealthProbe || !reflect.DeepEqual(c.Services, []string{"myapp-worker", "queue"}) || c.Role != "host" {
		t.Fatalf("%+v", c)
	}
}
