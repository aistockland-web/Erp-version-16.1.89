import test from "node:test";
import assert from "node:assert/strict";
import {
  buildInsightsUrl,
  isSafeInsightsPayload,
} from "../src/bridge-contract.js";

function safePayload() {
  return {
    agent_contract: {
      version: 1,
      mode: "READ_ONLY_AGGREGATES",
      source: "CLOSED_RETAIL_SALES_ONLY",
    },
    trend: [{ date: "2026-11-28", sales: 12450 }],
    categories: [{ category: "Women", sales: 8000 }],
    branches: [{ location_id: 4, location_name: "MEXICO BRANCH", sales: 12450 }],
    range: { from: "2026-11-22", to: "2026-11-28", month_from: "2026-11-01" },
    filters: { period: "7d", location_id: 0 },
    source: "CLOSED_RETAIL_SALES_ONLY",
    generated_at: "2026-11-29T06:00:00+03:00",
  };
}

test("builds the correct HTTPS route while preserving a WordPress subdirectory", () => {
  assert.equal(
    buildInsightsUrl("https://erp.example/stockland/"),
    "https://erp.example/stockland/wp-json/stockland/v16/agent/insights?period=7d",
  );
});

test("rejects non-HTTPS or credential/query-bearing base URLs", () => {
  assert.throws(() => buildInsightsUrl("http://erp.example"));
  assert.throws(() => buildInsightsUrl("https://user:pass@erp.example"));
  assert.throws(() => buildInsightsUrl("https://erp.example?debug=1"));
  assert.throws(() => buildInsightsUrl("https://erp.example/#fragment"));
});

test("accepts a well-shaped aggregate-only ERP response", () => {
  assert.equal(isSafeInsightsPayload(safePayload()), true);
});

test("rejects individual transaction rows and unknown fields", () => {
  const value = safePayload();
  value.recent_sales = [{ sale_id: "S-1", sales_total: 100 }];
  assert.equal(isSafeInsightsPayload(value), false);
});

test("rejects personal identity or arbitrary source fields", () => {
  const value = safePayload();
  value.employee_name = "private value";
  assert.equal(isSafeInsightsPayload(value), false);
});

test("rejects non-finite and over-sized aggregate series", () => {
  const badNumber = safePayload();
  badNumber.trend[0].sales = Number.NaN;
  assert.equal(isSafeInsightsPayload(badNumber), false);

  const tooMany = safePayload();
  tooMany.trend = Array.from({ length: 32 }, (_, index) => ({
    date: "2026-11-" + String(index + 1).padStart(2, "0"),
    sales: 0,
  }));
  assert.equal(isSafeInsightsPayload(tooMany), false);
});
