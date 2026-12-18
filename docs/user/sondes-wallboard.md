# Probes and wallboard

## Probes

A probe is the same `nocline-agent` binary with `role: probe`. It runs checks from another network point (e.g. an external VPS): http, tcp, dns, and icmp (icmp needs `CAP_NET_RAW`: `setcap cap_net_raw+ep` or Docker `cap_add: NET_RAW`). The hub never runs ICMP itself.

1. **Probes** menu (admin) → name + role (`primary`: same network as the hub, `external`: Internet view) → _Add_.
2. On the machine: `nocline-agent enroll --hub https://your-hub --token <prb_… token>`, then run `nocline-agent`.
3. On a check, choose **Execution: probes** (required for icmp/dns) and a **quorum**:
    - _majority_ (default): down if more than half of probes see a failure;
    - _any_: down as soon as one probe sees a failure (fast detection);
    - _all_: down only if every probe sees a failure.

Only active probes that responded recently count in the quorum. Each probe keeps only its latest result per check; history remains “state + events”.

## Wallboard

**Wallboards** menu (admin): create a screen (optionally scoped to one group, sub-groups included). The `…/wallboard/wb_…` URL is shown on create — keep it; it acts as the secret. An admin can show it again with **Show URL** (the token is stored encrypted; wallboards created before 1.1 need **New URL** once). **New URL** regenerates the token; the old link stops immediately. **Refresh screens** (admin or tech) reloads every screen showing the wallboard within ~10 seconds — handy after a layout or option change. **Revoke** deletes the screen. Open the URL fullscreen on a TV or Raspberry Pi — no login (recent Chromium recommended for kiosk).

On a touch kiosk, hide the system cursor (`unclutter -idle 0.01 -root`) and tweak Chromium’s `--force-device-scale-factor` if needed.

- Refreshes every 10s; the page reads a cached aggregate API (10s, `/api/wallboard/<token>`). After a deploy (new front build or `VERSION` bump), the API exposes `hub_revision`; when it changes, the screen **reloads itself** (kiosk included). Optional: `NOCLINE_DEPLOY_REVISION` in `.env` to force the marker.
- If no data arrives for 90s, a **stale data** banner appears and the last values stay visible.
- Content: **ALL GOOD / ATTENTION** header, problem list when needed, website rows with 24-minute history, server tiles at the bottom — layout adapts from small screens to TV.
- Problems explained by another one (sites behind a down server) are not repeated in the header: they show as **+N impacted** next to the root cause.
- Server tiles show live CPU (with peaks), RAM, load, and disk, how long ago the server last reported, and failing services or containers.
- When websites do not fit, the list flips page by page every 8 seconds. Recoveries of the last 30 minutes show at the bottom (“Back up … 3 min ago”).

**Display options** (per screen, on the Wallboards page): show websites and/or servers, **density** (automatic, or compact to fit more), **focus on problems** (while something is wrong, everything that is fine is hidden and counted instead), and a **sound on new incident** (click once on the screen to allow sound — browsers block it otherwise).

Use Redis for cache in production (`CACHE_STORE=redis`).
