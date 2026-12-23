#!/usr/bin/env python3
"""Замер качества и скорости на развёрнутом приложении. Только стандартная библиотека.

    python3 scripts/measure.py https://АДРЕС.run.app

25 описаний из tests/testset.json отправляются дважды: 50 последовательных запросов с паузой,
чтобы не превысить 10 запросов в минуту. Занимает около 6 минут.
Результат: results/results.json (все цифры) и results/results.md (таблица по каждому тесту).
"""
import datetime
import json
import math
import pathlib
import sys
import time
import urllib.error
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
PAUSE = 6.5   # секунд между началами запросов
ROUNDS = 2


def call(url, text):
    req = urllib.request.Request(url + "/api/claims", method="POST", data=json.dumps({"text": text}).encode(),
                                 headers={"Content-Type": "application/json", "User-Agent": "dtp-measure"})
    t = time.perf_counter()
    try:
        with urllib.request.urlopen(req, timeout=70) as r:
            status, body = r.status, json.load(r)
    except urllib.error.HTTPError as e:
        status = e.code
        try:
            body = json.load(e)
        except ValueError:
            body = {}
    except (urllib.error.URLError, TimeoutError) as e:
        status, body = 0, {"error": str(e)}
    return status, body, (time.perf_counter() - t) * 1000


def pct(values, p):
    """Перцентиль методом ближайшего ранга."""
    s = sorted(values)
    return s[max(0, math.ceil(p / 100 * len(s)) - 1)] if s else None


def main():
    if len(sys.argv) != 2 or not sys.argv[1].startswith("http"):
        sys.exit(__doc__)
    url = sys.argv[1].rstrip("/")
    cases = json.loads((ROOT / "tests/testset.json").read_text("utf-8"))
    runs, failed = [], []
    urllib.request.urlopen(url + "/health", timeout=60).read()  # прогрев: холодный старт меряем отдельно

    for rnd in range(1, ROUNDS + 1):
        for case in cases:
            started = time.monotonic()
            for attempt in range(3):
                status, body, ms = call(url, case["text"])
                if status in (201, 422):
                    break
                print(f"  {case['id']}: код {status} {body.get('error', '')}; повтор через 30 с")
                failed.append({"id": case["id"], "round": rnd, "status": status})
                if body.get("kind") == "daily_limit":
                    sys.exit("Суточный лимит приложения исчерпан. Запустите завтра или поднимите daily_limit.")
                time.sleep(30)
            else:
                sys.exit(f"{case['id']}: три ошибки подряд, замер остановлен.")
            got_route = body["decision"]["route"] if status == 201 else body.get("kind")
            claim = body.get("claim", {})
            fields = {k: {"expected": v, "got": claim.get(k), "ok": status == 201 and claim.get(k) == v} for k, v in case["expect"].items()}
            meta = body.get("meta", {})
            runs.append({"id": case["id"], "round": rnd, "ms": round(ms), "model_ms": meta.get("model_ms"), "route_expected": case["route"], "route": got_route,
                         "route_ok": got_route == case["route"], "fields": fields, "masked_ok": body.get("masked_count", 0) >= case.get("min_masked", 0),
                         "tokens_in": meta.get("tokens_in"), "tokens_out": meta.get("tokens_out")})
            wrong = [k for k, f in fields.items() if not f["ok"]]
            print(f"{rnd}/{ROUNDS} {case['id']} {ms / 1000:5.1f} с  маршрут {'верно ' if got_route == case['route'] else 'ОШИБКА'}  {('поля: ' + ', '.join(wrong)) if wrong else ''}")
            time.sleep(max(0, PAUSE - (time.monotonic() - started)))

    first = [r for r in runs if r["round"] == 1]
    second = {r["id"]: r for r in runs if r["round"] == 2}
    ms = [r["ms"] for r in runs]
    model = [r["model_ms"] for r in runs if r["model_ms"] is not None]
    f1 = [f["ok"] for r in first for f in r["fields"].values()]
    avg = lambda k: round(sum(r[k] for r in runs if r[k]) / max(1, sum(1 for r in runs if r[k])))
    out = {
        "url": url, "measured_at": datetime.datetime.now(datetime.timezone.utc).isoformat(timespec="seconds"), "tool": "scripts/measure.py, последовательно, 1 клиент",
        "requests": len(runs), "retries": len(failed), "p50_ms": pct(ms, 50), "p95_ms": pct(ms, 95), "max_ms": max(ms), "model_p50_ms": pct(model, 50),
        "cases": len(first), "route_correct": sum(r["route_ok"] for r in first), "fields_total": len(f1), "fields_correct": sum(f1),
        "route_stable": sum(r["route"] == second[r["id"]]["route"] for r in first), "masked_ok": all(r["masked_ok"] for r in first),
        "tokens_in_avg": avg("tokens_in"), "tokens_out_avg": avg("tokens_out"), "failed": failed, "runs": runs,
    }
    (ROOT / "results").mkdir(exist_ok=True)
    (ROOT / "results/results.json").write_text(json.dumps(out, ensure_ascii=False, indent=1), "utf-8")
    md = [f"# Результаты замера\n\n{out['measured_at']}, {url}\n", f"- Запросов: {out['requests']}, повторов из-за ошибок: {out['retries']}",
          f"- p50 {out['p50_ms'] / 1000:.1f} с, p95 {out['p95_ms'] / 1000:.1f} с, максимум {out['max_ms'] / 1000:.1f} с",
          f"- Маршрут верен: {out['route_correct']} из {out['cases']}", f"- Поля верны: {out['fields_correct']} из {out['fields_total']}",
          f"- Маршрут совпал при повторе: {out['route_stable']} из {out['cases']}\n", "| Тест | Ожидаемый маршрут | Получено | Ошибки в полях | Время, с |", "|---|---|---|---|---|"]
    for r in first:
        bad = "; ".join(f"{k}: ждали {f['expected']}, получили {f['got']}" for k, f in r["fields"].items() if not f["ok"])
        md.append(f"| {r['id']} | {r['route_expected']} | {r['route']}{'' if r['route_ok'] else ' ✗'} | {bad or 'нет'} | {r['ms'] / 1000:.1f} |")
    (ROOT / "results/results.md").write_text("\n".join(md) + "\n", "utf-8")
    print("\n" + "\n".join(md[1:6]) + "\n\nПолностью: results/results.json, results/results.md")


if __name__ == "__main__":
    main()
