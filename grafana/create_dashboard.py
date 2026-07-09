#!/usr/bin/env python3
"""Create IT-Storage ICMP monitoring dashboard in Grafana."""
import json, sys, base64, urllib.request, urllib.error

GRAFANA_URL = "http://localhost:3000"
AUTH_STR = base64.b64encode(b"Admin:zabbix").decode()

def grafana_get(path):
    req = urllib.request.Request(f"{GRAFANA_URL}{path}")
    req.add_header("Authorization", f"Basic {AUTH_STR}")
    with urllib.request.urlopen(req) as resp:
        return json.loads(resp.read())

def grafana_post(path, data):
    payload = json.dumps(data).encode()
    req = urllib.request.Request(f"{GRAFANA_URL}{path}", data=payload)
    req.add_header("Authorization", f"Basic {AUTH_STR}")
    req.add_header("Content-Type", "application/json")
    try:
        with urllib.request.urlopen(req) as resp:
            return json.loads(resp.read())
    except urllib.error.HTTPError as e:
        body = e.read().decode()
        print(f"ERROR HTTP {e.code}: {body[:500]}")
        sys.exit(1)

datasources = grafana_get("/api/datasources")
zabbix_ds = next((ds for ds in datasources if "zabbix" in ds.get("type","")), None)
if not zabbix_ds:
    print("ERROR: No Zabbix datasource found!")
    sys.exit(1)
DS_UID = zabbix_ds["uid"]
print(f"Zabbix datasource UID: {DS_UID}")

def make_query(group_name, host_name, item_name):
    host_filter = "/.*/" if host_name == "*" else host_name
    return {
        "datasource": {"type": "alexanderzobnin-zabbix-datasource", "uid": DS_UID},
        "queryType": "0",
        "rawQuery": False,
        "group": {"filter": group_name, "name": group_name},
        "host": {"filter": host_filter, "name": host_name},
        "application": {"name": ""},
        "item": {"filter": item_name, "name": item_name},
        "options": {},
        "functions": [],
    }

ALL_HOSTS = [
    "CIC2-SC2C207-STOR-OD18500-01",
    "CIC2-SC2C208-STOR-OD18500-02",
    "CIC2-SC2C210-NAS-Pacific9520-01",
    "CIC2-SC2C210-NAS-Pacific9520-02",
    "CIC2-SC2C210-NAS-Pacific9520-03",
    "CIC2-SC2C209-STOR-HF18000G5-01",
    "CIC2-SC2C210-STOR-HF18000G5-02",
    "CIC2-SC2C214-BKSTOR-AS5300G5-01",
    "CIC2-SC2C209-NAS-AS13000G5-M12-01",
    "CIC2-SC2C209-NAS-AS13000G5-M12-02",
    "CIC2-SC2C209-NAS-AS13000G5-M12-03",
]

dashboard = {
    "title": "IT-Storage 存储监控大屏",
    "tags": ["storage", "IT-Storage", "zabbix"],
    "timezone": "Asia/Shanghai",
    "schemaVersion": 39,
    "version": 1,
    "refresh": "30s",
    "time": {"from": "now-6h", "to": "now"},
    "timepicker": {
        "refresh_intervals": ["5s","10s","30s","1m","5m","15m","30m","1h","2h","1d"],
        "time_options": ["5m","15m","1h","6h","12h","24h","2d","7d","30d"]
    },
    "panels": [],
    "graphTooltip": 1,
    "editable": True,
    "liveNow": True,
}

def stat_p(title, desc, group, host, item, unit="none", dec=0, color="thresholds",
           thresholds=None, calcs="lastNotNull", opt_color=None):
    """Stat panel. In Grafana 11.6+:
    - fieldConfig.defaults.color.mode must be: thresholds|palette-classic|continuous-*
    - options.colorMode can be: value|background|none (controls how color is applied)
    """
    t = thresholds or [{"color": "green", "value": None}]
    opt_mode = opt_color or ("background" if color == "thresholds" else "value")
    return {
        "type": "stat",
        "title": title,
        "description": desc,
        "datasource": {"type": "alexanderzobnin-zabbix-datasource", "uid": DS_UID},
        "targets": [make_query(group, host, item)],
        "fieldConfig": {
            "defaults": {
                "unit": unit, "decimals": dec,
                "thresholds": {"mode": "absolute", "steps": t},
                "color": {"mode": color},
                "mappings": [],
                "min": 0, "max": 100 if unit == "percent" else None,
            },
            "overrides": []
        },
        "options": {
            "orientation": "auto",
            "reduceOptions": {"values": False, "calcs": [calcs], "fields": ""},
            "showThresholdLabels": False, "showThresholdMarkers": True,
            "colorMode": opt_mode, "graphMode": "area",
            "justifyMode": "auto", "textMode": "auto",
        }
    }

def ts_panel(title, desc, targets, unit="none", dec=2, w=12, h=8):
    return {
        "type": "timeseries", "title": title, "description": desc,
        "datasource": {"type": "alexanderzobnin-zabbix-datasource", "uid": DS_UID},
        "targets": targets,
        "gridPos": {"h": h, "w": w, "x": 0, "y": 0},
        "fieldConfig": {
            "defaults": {
                "unit": unit, "decimals": dec,
                "custom": {
                    "drawStyle": "line", "lineInterpolation": "smooth",
                    "lineWidth": 1, "fillOpacity": 15, "gradientMode": "opacity",
                    "spanNulls": False, "showPoints": "never", "pointSize": 3,
                    "stacking": {"mode": "none", "group": "A"},
                    "axisPlacement": "auto", "axisColorMode": "text",
                    "scaleDistribution": {"type": "linear"},
                    "hideFrom": {"tooltip": False, "viz": False, "legend": False},
                    "thresholdsStyle": {"mode": "off"}
                },
                "thresholds": {"mode": "absolute", "steps": [
                    {"color": "green", "value": None}, {"color": "red", "value": 80}
                ]},
                "color": {"mode": "palette-classic"}, "mappings": [], "min": 0,
            },
            "overrides": []
        },
        "options": {
            "legend": {
                "showLegend": True, "displayMode": "table",
                "placement": "bottom",
                "calcs": ["lastNotNull", "avg", "max", "min"],
            },
            "tooltip": {"mode": "multi", "sort": "desc"},
        }
    }

# ========== ROW 1: Overview ==========
panels = dashboard["panels"]
panels.append({"collapsed": False, "gridPos": {"h": 1, "w": 24, "x": 0, "y": 0},
               "id": 1, "panels": [], "title": "📊 全局概览", "type": "row"})

# 1.1 Total hosts
p = stat_p("监控主机数", "", "IT-Storage", "*", "ICMP ping", unit="none", dec=0,
           calcs="count")
p["id"] = 2; p["gridPos"] = {"h": 4, "w": 3, "x": 0, "y": 1}
p["fieldConfig"]["defaults"]["noValue"] = "0"
p["options"]["colorMode"] = "none"; p["options"]["graphMode"] = "none"
panels.append(p)

# 1.2 Online hosts count (ICMP ping = 0 means reachable)
p = stat_p("在线主机数", "", "IT-Storage", "*", "ICMP ping", unit="none", dec=0,
           calcs="count",
           thresholds=[{"color": "#bf1b00", "value": None},
                      {"color": "#e0752d", "value": 4},
                      {"color": "#299c46", "value": 8}])
p["id"] = 3; p["gridPos"] = {"h": 4, "w": 3, "x": 3, "y": 1}
panels.append(p)

# 1.3 Offline count (loss = 100 means offline)
p = stat_p("离线主机数", "", "IT-Storage", "*", "ICMP loss", unit="none", dec=0,
           calcs="count",
           thresholds=[{"color": "#299c46", "value": None},
                      {"color": "#e0752d", "value": 1},
                      {"color": "#bf1b00", "value": 3}])
p["id"] = 4; p["gridPos"] = {"h": 4, "w": 3, "x": 6, "y": 1}
panels.append(p)

# 1.4 Avg response time
p = stat_p("平均响应延迟", "", "IT-Storage", "*", "ICMP response time",
           unit="s", dec=3, calcs="mean",
           thresholds=[{"color": "#299c46", "value": None},
                      {"color": "#e0752d", "value": 0.01},
                      {"color": "#bf1b00", "value": 0.05}])
p["id"] = 5; p["gridPos"] = {"h": 4, "w": 3, "x": 9, "y": 1}
panels.append(p)

# 1.5 Avg loss
p = stat_p("平均丢包率", "", "IT-Storage", "*", "ICMP loss",
           unit="percent", dec=1, calcs="mean",
           thresholds=[{"color": "#299c46", "value": None},
                      {"color": "#e0752d", "value": 1},
                      {"color": "#bf1b00", "value": 5}])
p["id"] = 6; p["gridPos"] = {"h": 4, "w": 3, "x": 12, "y": 1}
panels.append(p)

# 1.6 Max response time
p = stat_p("最大响应延迟", "", "IT-Storage", "*", "ICMP response time",
           unit="s", dec=3, calcs="max",
           thresholds=[{"color": "#299c46", "value": None},
                      {"color": "#e0752d", "value": 0.05},
                      {"color": "#bf1b00", "value": 0.1}])
p["id"] = 7; p["gridPos"] = {"h": 4, "w": 3, "x": 15, "y": 1}
panels.append(p)

# 1.7 Min response time
p = stat_p("最小响应延迟", "", "IT-Storage", "*", "ICMP response time",
           unit="s", dec=3, calcs="min",
           thresholds=[{"color": "#299c46", "value": None},
                      {"color": "#e0752d", "value": 0.01},
                      {"color": "#bf1b00", "value": 0.05}])
p["id"] = 8; p["gridPos"] = {"h": 4, "w": 3, "x": 18, "y": 1}
panels.append(p)

# 1.8 Online rate
p = stat_p("在线率", "", "IT-Storage", "*", "ICMP ping状态",
           unit="percent", dec=1, calcs="mean",
           thresholds=[{"color": "#bf1b00", "value": None},
                      {"color": "#e0752d", "value": 80},
                      {"color": "#299c46", "value": 95}])
p["id"] = 9; p["gridPos"] = {"h": 4, "w": 3, "x": 21, "y": 1}
panels.append(p)

# ========== ROW 2: Per-Host Status Grid ==========
row2_y = 5
panels.append({"collapsed": False, "gridPos": {"h": 1, "w": 24, "x": 0, "y": row2_y},
               "id": 10, "panels": [],
               "title": "🟢 主机在线状态", "type": "row"})

y_pos = row2_y + 1
for idx, hn in enumerate(ALL_HOSTS):
    p = stat_p(hn, "", "IT-Storage", hn, "ICMP ping", unit="none", dec=0,
               calcs="lastNotNull",
               thresholds=[{"color": "#bf1b00", "value": None},
                          {"color": "#e0752d", "value": 1},
                          {"color": "#299c46", "value": 1}])
    p["id"] = 100 + idx
    col = (idx % 4) * 6
    row_off = idx // 4
    p["gridPos"] = {"h": 5, "w": 6, "x": col, "y": y_pos + row_off * 5}
    p["fieldConfig"]["defaults"]["mappings"] = [
        {"type": "value", "options": {
            "0": {"color": "green", "text": "🟢 在线"},
            "1": {"color": "red", "text": "🔴 离线"}
        }}
    ]
    p["options"]["graphMode"] = "none"
    p["options"]["colorMode"] = "background"
    panels.append(p)

status_end = y_pos + ((len(ALL_HOSTS) - 1) // 4 + 1) * 5

# ========== ROW 3: Response Time ==========
panels.append({"collapsed": False,
               "gridPos": {"h": 1, "w": 24, "x": 0, "y": status_end},
               "id": 20, "panels": [],
               "title": "📈 ICMP 响应时间趋势",
               "type": "row"})

rt_targets = [make_query("IT-Storage", hn, "ICMP response time") for hn in ALL_HOSTS[:6]]
p = ts_panel("ICMP 响应时间", "", rt_targets, unit="s", dec=3, w=24, h=8)
p["gridPos"] = {"h": 8, "w": 24, "x": 0, "y": status_end + 1}
p["id"] = 21
panels.append(p)

# ========== ROW 4: Packet Loss ==========
loss_row_y = status_end + 9
panels.append({"collapsed": False,
               "gridPos": {"h": 1, "w": 24, "x": 0, "y": loss_row_y},
               "id": 22, "panels": [],
               "title": "📉 ICMP 丢包率趋势",
               "type": "row"})

loss_targets = [make_query("IT-Storage", hn, "ICMP loss") for hn in ALL_HOSTS[:6]]
p = ts_panel("ICMP 丢包率", "", loss_targets, unit="percent", dec=1, w=24, h=8)
p["gridPos"] = {"h": 8, "w": 24, "x": 0, "y": loss_row_y + 1}
p["id"] = 23
panels.append(p)

# ========== ROW 5: Ping Status Timeline ==========
ping_row_y = loss_row_y + 9
panels.append({"collapsed": False,
               "gridPos": {"h": 1, "w": 24, "x": 0, "y": ping_row_y},
               "id": 24, "panels": [],
               "title": "🔄 Ping 在线状态历史",
               "type": "row"})

ping_t = [make_query("IT-Storage", hn, "ICMP ping") for hn in ALL_HOSTS[:6]]
loss_t = [make_query("IT-Storage", hn, "ICMP loss") for hn in ALL_HOSTS[:6]]

p = ts_panel("ICMP Ping 在线状态", "0=在线 1=离线",
             ping_t, unit="none", dec=0, w=12, h=7)
p["gridPos"] = {"h": 7, "w": 12, "x": 0, "y": ping_row_y + 1}
p["id"] = 25
panels.append(p)

p2 = ts_panel("ICMP 丢包率详情", "",
              loss_t, unit="percent", dec=1, w=12, h=7)
p2["gridPos"] = {"h": 7, "w": 12, "x": 12, "y": ping_row_y + 1}
p2["id"] = 26
panels.append(p2)

# ========== Send ==========
payload = {"dashboard": dashboard, "overwrite": True}
result = grafana_post("/api/dashboards/db", payload)
print(f"Dashboard created!")
print(f"  URL: http://localhost:3000{result.get('url','')}")
print(f"  Status: {result.get('status','')}")
