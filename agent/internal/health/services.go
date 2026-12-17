package health

import (
	"path/filepath"
	"sort"
	"strings"
)

// knownServices : services serveur courants, surveillés automatiquement s'ils sont activés.
// Motifs glob sur le nom d'unité sans « .service ».
var knownServices = []string{
	"nginx", "apache2", "httpd", "caddy", "haproxy", "traefik", "varnish",
	"php*-fpm", "php-fpm",
	"mysql", "mysqld", "mariadb", "postgresql", "postgresql@*", "mongod", "redis", "redis-server", "valkey", "valkey-server", "memcached",
	"elasticsearch", "opensearch", "meilisearch", "typesense", "rabbitmq-server",
	"docker", "containerd", "supervisor", "supervisord",
	"postfix", "dovecot", "exim4", "opendkim", "rspamd",
	"cron", "crond", "ssh", "sshd", "fail2ban", "ufw",
	"horizon", "laravel-*", "pm2-*", "gunicorn*", "uwsgi",
}

// matchKnown filtre une liste d'unités activées (sortie de list-unit-files) sur les services connus + extra.
func matchKnown(unitFiles string, extra []string) []string {
	want := map[string]bool{}
	for _, e := range extra {
		want[strings.TrimSuffix(e, ".service")] = true
	}
	var out []string
	seen := map[string]bool{}
	for _, line := range strings.Split(unitFiles, "\n") {
		f := strings.Fields(line)
		if len(f) == 0 || !strings.HasSuffix(f[0], ".service") {
			continue
		}
		name := strings.TrimSuffix(f[0], ".service")
		if strings.HasSuffix(name, "@") || seen[name] {
			continue // gabarit d'unité (pas une instance)
		}
		ok := want[name]
		for _, pat := range knownServices {
			if m, _ := filepath.Match(pat, name); m {
				ok = true
				break
			}
		}
		if ok {
			seen[name] = true
			out = append(out, name)
		}
	}
	for e := range want {
		if !seen[e] {
			out = append(out, e)
		}
	}
	sort.Strings(out)
	return out
}

// parseShow lit la sortie de « systemctl show -p Id -p ActiveState -p SubState -p LoadState -p Type -p Result u1 u2… ».
// Un service oneshot (souvent déclenché par un timer) inactif après une exécution réussie est sain.
func parseShow(out string) []Service {
	var res []Service
	for _, block := range strings.Split(strings.TrimSpace(out), "\n\n") {
		props := map[string]string{}
		for _, line := range strings.Split(block, "\n") {
			if k, v, ok := strings.Cut(line, "="); ok {
				props[k] = strings.TrimSpace(v)
			}
		}
		if props["Id"] == "" || props["LoadState"] == "not-found" {
			continue
		}
		svc := Service{
			Name:  strings.TrimSuffix(props["Id"], ".service"),
			State: props["ActiveState"],
			Sub:   props["SubState"],
		}
		if props["Type"] == "oneshot" && svc.State == "inactive" && props["Result"] == "success" {
			svc.State, svc.Sub = "active", "exited"
		}
		res = append(res, svc)
	}
	return res
}
