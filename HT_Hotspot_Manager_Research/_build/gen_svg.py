"""Hand-laid SVG exports of the architecture diagrams (editable SVG; Mermaid sources alongside)."""
import sys, os
from html import escape as esc
OUT = sys.argv[1]

STYLE = """<style>
text{font-family:Inter,Segoe UI,Arial,sans-serif;fill:#1b2430}
.t{font-size:13px;font-weight:600}.s{font-size:11px;fill:#3d4a5c}.h{font-size:15px;font-weight:700;fill:#1F3864}
.zone{fill:#f4f7fb;stroke:#9fb3cf;stroke-width:1.5;rx:14}
.edge{fill:#f3faf3;stroke:#8fbf8f;stroke-width:1.5;rx:14}
.gw{fill:#fff8ec;stroke:#d9b26a;stroke-width:1.5;rx:14}
.box{fill:#ffffff;stroke:#2F5597;stroke-width:1.3;rx:8}
.db{fill:#e9effa;stroke:#2F5597;stroke-width:1.3}
.ln{stroke:#2F5597;stroke-width:1.6;fill:none;marker-end:url(#a)}
.dash{stroke:#7a7a7a;stroke-width:1.4;fill:none;stroke-dasharray:6 4;marker-end:url(#a)}
.lab{font-size:10.5px;fill:#2F5597;font-weight:600}
</style>
<defs><marker id="a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0L10,5L0,10z" fill="#2F5597"/></marker></defs>"""


def box(x, y, w, h, title, sub="", cls="box"):
    s = f'<rect class="{cls}" x="{x}" y="{y}" width="{w}" height="{h}"/>'
    s += f'<text class="t" x="{x + w / 2}" y="{y + (h / 2 if not sub else h / 2 - 5)}" text-anchor="middle" dominant-baseline="middle">{esc(title)}</text>'
    if sub:
        for i, line in enumerate(sub.split("|")):
            s += f'<text class="s" x="{x + w / 2}" y="{y + h / 2 + 11 + i * 13}" text-anchor="middle">{esc(line)}</text>'
    return s


def db(x, y, w, h, title, sub=""):
    e = 9
    s = (f'<path class="db" d="M{x},{y + e} a{w / 2},{e} 0 0 1 {w},0 v{h - 2 * e} a{w / 2},{e} 0 0 1 -{w},0 z"/>'
         f'<path class="db" d="M{x},{y + e} a{w / 2},{e} 0 0 0 {w},0" fill="none"/>')
    s += f'<text class="t" x="{x + w / 2}" y="{y + h / 2 + 2}" text-anchor="middle">{esc(title)}</text>'
    if sub:
        s += f'<text class="s" x="{x + w / 2}" y="{y + h / 2 + 17}" text-anchor="middle">{sub}</text>'
    return s


def line(x1, y1, x2, y2, cls="ln", label=None, lx=None, ly=None, both=False):
    s = f'<path class="{cls}" d="M{x1},{y1} L{x2},{y2}"' + (' marker-start="url(#a)"' if both else '') + '/>'
    if label:
        s += f'<text class="lab" x="{lx if lx is not None else (x1 + x2) / 2 + 6}" y="{ly if ly is not None else (y1 + y2) / 2}">{label}</text>'
    return s


def system():
    W, H = 1100, 760
    s = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}">', STYLE,
         f'<rect width="{W}" height="{H}" fill="#ffffff"/>',
         '<text class="h" x="20" y="28" style="font-size:18px">HT Hotspot Manager — proposed system architecture</text>',
         '<text class="s" x="20" y="46">Modular monolith in the cloud · identical edge stack on site · vendor adapters · FreeRADIUS standard schema</text>']
    # cloud zone
    s.append('<rect class="zone" x="20" y="62" width="1060" height="270"/>')
    s.append('<text class="h" x="36" y="86">HTREASURE Cloud — Model B (SaaS) / control plane for Model C</text>')
    s.append(box(40, 100, 200, 56, "Admin PWA", "operators · MSPs · resellers|cashiers · end-customer portal"))
    s.append(box(270, 100, 330, 56, "Modular monolith (API)", "tenants · sites · products · vouchers · resellers|reports · subscriptions · notifications · audit"))
    s.append(box(630, 88, 200, 80, "Payment connectors", "operator-owned keys|Paystack · Flutterwave|M-Pesa · Stripe"))
    s.append(box(860, 100, 200, 56, "Update & provisioning", "signed manifests · .rsc preview|approval · rollback"))
    s.append(box(270, 180, 160, 50, "Policy compiler", "vendor-neutral → VSAs"))
    s.append(box(440, 180, 160, 50, "Reconciler", "stale sessions · CoA/DM"))
    s.append(box(630, 180, 200, 50, "FreeRADIUS 3.2", "RadSec TCP 2083 only"))
    s.append(box(860, 180, 200, 50, "Monitoring & backup", "metrics · encrypted backups"))
    s.append(db(330, 252, 260, 66, "PostgreSQL", "schemas: ht · radius · sync · audit (RLS)"))
    s.append(db(630, 252, 200, 66, "Valkey", "cache · job queue"))
    s.append(line(240, 128, 268, 128))
    s.append(line(600, 128, 628, 128, both=True))
    s.append(line(435, 156, 435, 250))
    s.append(line(730, 230, 590, 270))
    s.append(line(600, 140, 660, 252))
    # edge zone
    s.append('<rect class="edge" x="20" y="372" width="520" height="200"/>')
    s.append('<text class="h" x="36" y="396">Site edge — Model A (on-prem) / Model C (hybrid)</text>')
    s.append(box(40, 410, 230, 60, "HT Edge agent", "local admin · cached portal|offline vouchers · sync outbox"))
    s.append(box(290, 410, 230, 60, "FreeRADIUS 3.2", "LAN only · local auth & accounting"))
    s.append(db(150, 490, 260, 66, "PostgreSQL (same schema)", "authoritative while offline"))
    s.append(line(155, 470, 220, 490))
    s.append(line(405, 470, 340, 490))
    # gateways zone
    s.append('<rect class="gw" x="580" y="372" width="500" height="200"/>')
    s.append('<text class="h" x="596" y="396">Gateways — vendor adapters (no traffic passes through HT)</text>')
    s.append(box(600, 410, 220, 58, "MikroTik RouterOS 7.22+", "Phase 1 · hotspot · RADIUS · CoA|Rate/Total-Limit · REST · WireGuard"))
    s.append(box(840, 410, 220, 58, "OpenWrt 25.12 + uspot", "Phase 5 · RADIUS · DM|limited CoA"))
    s.append(box(600, 490, 220, 58, "TP-Link Omada 6.2.10+", "Phase 5 · external portal API|no hotspot CoA"))
    s.append(box(840, 490, 220, 58, "Ubiquiti UniFi 9.1+", "Phase 5 · external portal API|CoA unreliable"))
    # connectors
    s.append(line(155, 410, 300, 158, label="WireGuard + mTLS · store-and-forward sync (to API)", lx=40, ly=356, both=True))
    s.append(line(600, 440, 522, 440, label="RADIUS 1812/1813", lx=528, ly=432, both=True))
    s.append(line(710, 410, 730, 232, cls="dash", label="RadSec (cloud-only sites)", lx=726, ly=356))
    s.append(line(950, 410, 960, 156, cls="dash", label=".rsc preview → admin approves", lx=900, ly=300))
    # users
    s.append(box(380, 620, 340, 60, "Hotspot users", "vouchers · subscriptions · paid access · free guest|portal over valid TLS · RFC 8910 option 114"))
    s.append(line(600, 620, 700, 550))
    s.append(line(640, 620, 900, 550))
    s.append('<text class="s" x="20" y="720">Design rules: start as a modular monolith (no Kubernetes); RADIUS/DB never exposed publicly; HT never forwards subscriber traffic;</text>')
    s.append('<text class="s" x="20" y="736">HT never holds end-user funds; edge keeps essential local operation during WAN or cloud outages.</text>')
    s.append('</svg>')
    return "\n".join(s)


def seq(title, actors, steps, notes_at=None, W=1000):
    H = 110 + 40 * len(steps) + 30
    xs = [100 + i * ((W - 200) / (len(actors) - 1)) for i in range(len(actors))]
    s = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}">', STYLE,
         f'<rect width="{W}" height="{H}" fill="#ffffff"/>', f'<text class="h" x="20" y="28" style="font-size:17px">{title}</text>']
    for x, a in zip(xs, actors):
        s.append(box(x - 85, 44, 170, 36, a))
        s.append(f'<path d="M{x},80 L{x},{H - 20}" stroke="#9fb3cf" stroke-dasharray="4 4"/>')
    y = 110
    for st in steps:
        if st[0] == "note":
            s.append(f'<rect x="{xs[0] - 60}" y="{y - 16}" width="{xs[-1] - xs[0] + 120}" height="24" fill="#fff8ec" stroke="#d9b26a" rx="5"/>')
            s.append(f'<text class="s" x="{(xs[0] + xs[-1]) / 2}" y="{y}" text-anchor="middle" style="font-weight:600">{esc(st[1])}</text>')
        else:
            a, b, label, dashed = st
            x1, x2 = xs[a], xs[b]
            if a == b:
                s.append(f'<path class="ln" d="M{x1},{y - 6} h40 v14 h-36"/>')
                if a == len(xs) - 1:
                    s.append(f'<text class="s" x="{x1 - 8}" y="{y + 4}" text-anchor="end">{esc(label)}</text>')
                else:
                    s.append(f'<text class="s" x="{x1 + 48}" y="{y + 4}">{esc(label)}</text>')
            else:
                s.append(f'<path class="{"dash" if dashed else "ln"}" d="M{x1},{y} L{x2 - (6 if x2 > x1 else -6)},{y}"/>')
                s.append(f'<text class="s" x="{(x1 + x2) / 2}" y="{y - 6}" text-anchor="middle">{esc(label)}</text>')
        y += 40
    s.append('</svg>')
    return "\n".join(s)


os.makedirs(OUT, exist_ok=True)
open(os.path.join(OUT, "system_architecture.svg"), "w").write(system())
open(os.path.join(OUT, "hybrid_sync.svg"), "w").write(seq(
    "Hybrid edge — offline authentication and store-and-forward sync",
    ["Hotspot user", "MikroTik gateway", "HT Edge", "HT Cloud"],
    [("note", "WAN or HT cloud outage begins — local operation continues"),
     (0, 1, "Connect; redirect to portal (served by edge)", False),
     (0, 2, "Enter voucher code", False),
     (2, 2, "Verify hash / Ed25519 signature; check offline_policy limits", False),
     (2, 1, "Access-Accept: Session-Timeout, Mikrotik-Rate-Limit, Total-Limit", True),
     (1, 2, "Accounting Start / Interim-Update", False),
     (2, 2, "radacct + sync.outbox (ULID, idempotent)", False),
     ("note", "Connectivity restored"),
     (2, 3, "Push outbox batch over WireGuard + mTLS", False),
     (3, 3, "Merge: voucher state = max; counters = sum; payments cloud-authoritative", False),
     (3, 2, "Ack + pull new products / vouchers / policies", True)]))
open(os.path.join(OUT, "payment_flow.svg"), "w").write(seq(
    "Paid access — funds settle to the operator's own merchant account",
    ["End user (phone)", "HT portal", "Paystack / Flutterwave", "HT API"],
    [(0, 1, "Choose plan · pay", False),
     (1, 2, "Initialise with OPERATOR key / subaccount", False),
     (2, 0, "Checkout: card · transfer · USSD", True),
     (2, 3, "Webhook (Paystack: HMAC-SHA512 signed)", False),
     (3, 2, "Re-verify transaction by reference", False),
     (3, 3, "Idempotent payment row → issue access account", False),
     (3, 1, "Credentials → auto-login to gateway", True),
     ("note", "Settlement goes directly to the operator — HTREASURE never holds end-user funds (avoids CBN PSSP licensing exposure)")]))
print("svg ok")
