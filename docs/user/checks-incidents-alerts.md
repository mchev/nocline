# Checks, incidents, and alerts

## Checks

Types: `http` (status, optional keyword), `tcp` (`host:port`), `agent` (has the server checked in recently?), `icmp` and `dns` (probe-only — see [Probes and wallboard](sondes-wallboard)). HTTP/TCP/agent checks run from the hub every minute according to their interval.

A check goes **down** after N consecutive failures (default 2), then **up** on the first success. Only **state changes** are stored in history.

### Advanced HTTP options

Under **Advanced request options** on an HTTP check: method (GET, HEAD, POST…), extra headers (`Name: value`, one per line), request body, follow redirects, TLS verification, expected HTTP code, a keyword the page must (or must not) contain, a **JSON field** to read (`data.status`, `items.0.id`) with an optional expected value, and authentication (username/password or bearer token — stored encrypted, never shown again).

### Dependencies

**Depends on** (check settings) tells Nocline that a check cannot work without another one — e.g. a site behind a load balancer. Monitors attached to a server already depend on that server's agent. When the parent is down too, the child incident is marked as a **consequence**: it gets no alert of its own and the parent incident lists it (“Also affected”). Alerts for a check that has a parent wait about 2 minutes, to give the parent time to be confirmed down first.

### Organize monitors

Each check can have a **group**, a **category** (website, server, mail, DNS, network, other), and free **tags** (e.g. `prod`, `wordpress`).

On **Checks**:

- **Group by** group, category, status, type, or none; groups collapse and show down counts (groups with problems float to the top).
- **Filter** by group, category, status, or search name / target / tag (click a tag to filter). View preferences are saved in the browser.
- **Bulk actions**: select checks → assign group / category / tags, pause, resume, or delete (admin).
- Edit, pause, or delete from each row.

**Servers** uses the same grouping, search, tags, and inline edit patterns.

## Incidents

A failure opens one **incident** per check until it recovers. **Incidents** shows the last 30 days at a glance (count, average time to acknowledge, average outage length) and lists open or all incidents, with their consequences grouped under the root cause.

Each incident has its own page: timeline (opened, status changes, alerts sent or failed, acknowledgement, notes, resolution), root cause or consequences, and actions for `tech` and `admin`: **acknowledge**, add a **note**, or **close** it by hand with an optional note (if the check is still failing, it stays silent until it recovers). Every page refreshes by itself.

## Alerts

**Alerts** menu (admin): **email (SMTP)**, **Slack**, **Discord**, **Microsoft Teams** (Workflows webhook), **Telegram** (bot), **ntfy**, **Gotify**, **Brevo** (API), generic **webhook** JSON, and **phone & browser notifications** (below). Messages link back to the incident page.

### Phone & browser notifications

Nocline can be installed like an app (browser menu → _Install_ / _Add to Home Screen_). In **Settings → Profile → Notifications on this device**, click **Turn on notifications**: alerts then pop up on that phone or computer, even when Nocline is closed. The channel is created automatically the first time; an admin can pause it on the **Alerts** page. On iPhone/iPad, add Nocline to the Home Screen first (iOS 16.4+). Requires HTTPS. The key pair is generated once and kept in `storage/app/private/webpush-vapid.json` (or set `NOCLINE_WEBPUSH_PUBLIC_KEY` / `NOCLINE_WEBPUSH_PRIVATE_KEY`).

### Channels per group

**Groups → edit group**: tick **alert channels** for checks in that group. **No selection** = legacy behaviour (all active channels). Route “Acme client” Slack only for that folder’s incidents.

### Snooze

On a check or from **Incidents**: **Snooze 4h** stops notifications (incident still visible). When snooze ends, if the incident is still open and was not notified, alerting resumes (`nocline:alerts:release-snoozes` every minute).

### Slow HTTP responses

On an **HTTP** check: **Slow response alert (ms)** — after N slow measurements in a row (_slow streak_, default = failure threshold), the check goes **down** with a “Slow response…” incident. Each channel has **Send test**; secrets are never shown again on edit (leave blank to keep). Custom systems (WhatsApp, Telegram…): [notification adapters](/contributing/notification-adapters). One notification per channel on open and resolve (deduped). Channel settings are encrypted at rest.
