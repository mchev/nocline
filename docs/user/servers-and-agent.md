# Servers and agent

**Groups** (see [Add monitors](surveiller#groups)) are folders for servers and checks.

## Enroll a server

1. **Servers** → name (+ optional group) → _Add_. An enrollment token is shown **once** (valid 24h, single use). **Token** generates a new one. The binary comes from the **official GitHub release** matching your hub version — the server must reach `github.com` over HTTPS.
2. On the server: `nocline-agent enroll --hub https://your-hub --token <token>`. The permanent token is written to `/etc/nocline-agent/config.yaml` (mode `0600`).
3. Run `nocline-agent` (systemd recommended). The server shows **online** after the first push; **offline** after ~3 minutes without data.

_Revoke_ invalidates the permanent token (the agent gets 401). No inbound port is required: the agent pushes to the hub over HTTPS.

## Archive a server (admin)

Retiring a machine but want to keep its history? **Archive** it (from the delete dialog, or the server list): no more checks or alerts, open incidents are closed without a “resolved” notification, and the server leaves the dashboard, lists, and wallboard. **Servers → Archived** lists them; **Restore** turns monitoring back on.

## Delete a server (admin)

**Servers** list or server page → **Delete server** (modal). On the hub: record and API token removed, metric history cleared, the server's own checks (agent presence, load, services) and their incidents deleted; linked monitors stay but are detached from this server. The agent **keeps running** on the machine until you stop it — the modal shows systemd commands to remove the service, binary (`/usr/local/bin/nocline-agent`), and config (`/etc/nocline-agent/`).

## Update the agent

### Automatic updates (recommended)

Per server: **Servers → server page → nocline-agent section** — _Automatic updates_ (on by default). The hub offers updates via ingest only when this is enabled and `NOCLINE_AGENT_AUTO_UPDATE` is not `false` in `.env`.

The agent accepts updates by default (`auto_update: false` in `/etc/nocline-agent/config.yaml` opts out). Downloads are verified (SHA256), with at most one attempt every 6 hours.

### Manual update

On an **already enrolled** server, use the _update available_ badge command (or `curl -fsSL https://your-hub/install/agent-update.sh | sudo sh`). **Do not** re-run the full install line on production: it re-enrolls, invalidates the old token while the old process still runs → 401 and “offline” until you restart manually.

## Reboot after kernel updates

About **once per hour** the agent reports whether the OS wants a reboot (`/var/run/reboot-required` on Debian/Ubuntu, or `needs-restarting -r` on RHEL/Alma). The hub shows a **Reboot pending** banner on the server list and detail page; channels get an alert on first detection, plus a **daily digest at 08:05** while reboot is still pending (`nocline:hosts:reboot-remind`). Disable with `NOCLINE_REBOOT_REQUIRED_ALERTS=false` and/or `NOCLINE_REBOOT_REQUIRED_DAILY_REMIND=false`.

## Metrics

The server page shows **CPU, RAM, disk** over **24h**, **7 days**, or **30 days** (1 min, 5 min, or 1h rollups).

## Services, containers, and disks

The **System health** panel on the server page shows, refreshed about every minute:

- **Services**: common server services running under systemd (nginx, PHP-FPM, MySQL/MariaDB, PostgreSQL, Redis, Supervisor, Horizon, cron, SSH…) are detected automatically. Add your own with `services: [myapp-worker]` in `/etc/nocline-agent/config.yaml`.
- **Containers**: Docker containers that belong to a Compose project, or carry the label `nocline.monitor=true` (`nocline.monitor=false` excludes one).
- **Disks**: every real partition with its fill level (inodes too when they run low).
- **Busiest processes**: captured only during a CPU or memory peak, so you can see what caused it.
- Swap, disk wait (iowait), and network traffic.

Each service and container is watched like a monitor: if it stays stopped, crashed, unhealthy, or restarting for about **2 minutes**, an incident opens and your channels are alerted. Not interested in one of them? **Ignore** it on the server page (and **Watch** to turn it back on). Items that disappear from the server are removed after a day.

Everything is read-only and cheap: one `systemctl show` and one Docker API call per minute. Turn it off with `health_probe: false` in the agent config.

## Load alerts

By default Nocline opens an incident if **CPU, RAM, or disk** (the fullest partition) stays above **90%** for **5 consecutive minutes** (per-minute average). Per server: **Servers → Load alerts** (thresholds, duration, optional 1 min load). Sparklines use the same thresholds for colors.

Every 30s the agent sends reduced aggregates; the hub stores rollups only (7d @ 1 min, 90d @ 5 min, 2y @ 1h). Building the agent: `agent/README.md`.
