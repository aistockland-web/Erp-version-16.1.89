import test from "node:test";
import assert from "node:assert/strict";
import {
  canonicalRequest,
  readRequestBodyLimited,
  safeEqualHex,
  sha256Hex,
  signCanonicalRequest,
  validateDispatchPayload,
  verifySignedRequest,
} from "../src/security.js";

const SECRET = "stockland-test-secret-that-is-at-least-32-bytes-long";
const NOW = 1795910400;

async function signedRequest(body, {
  timestamp = String(NOW),
  nonce = "nonce_1234567890123456",
  idempotencyKey = "stockland-job-0001",
} = {}) {
  const rawBody = JSON.stringify(body);
  const bodyHash = await sha256Hex(rawBody);
  const canonical = canonicalRequest({
    method: "POST",
    pathname: "/v1/dispatch",
    timestamp,
    nonce,
    idempotencyKey,
    bodyHash,
  });
  const signature = await signCanonicalRequest(SECRET, canonical);

  return new Request("https://worker.example/v1/dispatch", {
    method: "POST",
    headers: {
      "content-type": "application/json",
      "x-stockland-timestamp": timestamp,
      "x-stockland-nonce": nonce,
      "x-stockland-idempotency-key": idempotencyKey,
      "x-stockland-signature": signature,
    },
    body: rawBody,
  });
}

test("canonical request includes replay-sensitive fields", () => {
  const canonical = canonicalRequest({
    method: "post",
    pathname: "/v1/dispatch",
    timestamp: "1795910400",
    nonce: "nonce-1234567890123456",
    idempotencyKey: "stockland-job-0001",
    bodyHash: "a".repeat(64),
  });

  assert.equal(
    canonical,
    [
      "POST",
      "/v1/dispatch",
      "1795910400",
      "nonce-1234567890123456",
      "stockland-job-0001",
      "a".repeat(64),
    ].join("\n"),
  );
});

test("valid HMAC request verifies", async () => {
  const request = await signedRequest({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
  });
  const result = await verifySignedRequest(request, SECRET, { nowSeconds: NOW });

  assert.equal(result.ok, true);
  assert.equal(result.nonce, "nonce_1234567890123456");
});

test("expired timestamp is rejected", async () => {
  const request = await signedRequest({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
  });
  const result = await verifySignedRequest(request, SECRET, {
    nowSeconds: NOW + 301,
  });

  assert.equal(result.ok, false);
  assert.equal(result.reason, "timestamp_expired");
});

test("signature tampering is rejected", async () => {
  const original = await signedRequest({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
  });
  const tampered = new Request(original.url, {
    method: "POST",
    headers: original.headers,
    body: JSON.stringify({
      erp_job_id: "job_00002",
      operation: "ERP_REPORT_READ",
    }),
  });
  const result = await verifySignedRequest(tampered, SECRET, { nowSeconds: NOW });

  assert.equal(result.ok, false);
  assert.equal(result.reason, "signature_mismatch");
});

test("query strings are rejected as unsigned input", async () => {
  const original = await signedRequest({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
  });
  const queryRequest = new Request(\`\${original.url}?branch=other\`, {
    method: "POST",
    headers: original.headers,
    body: await original.clone().text(),
  });
  const result = await verifySignedRequest(queryRequest, SECRET, { nowSeconds: NOW });

  assert.equal(result.ok, false);
  assert.equal(result.reason, "query_not_allowed");
});

test("dispatch payload rejects extra fields and unknown operations", () => {
  assert.equal(validateDispatchPayload({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
  }).ok, true);

  assert.equal(validateDispatchPayload({
    erp_job_id: "job_00001",
    operation: "ERP_REPORT_READ",
    prompt: "untrusted content",
  }).ok, false);

  assert.equal(validateDispatchPayload({
    erp_job_id: "job_00001",
    operation: "DELETE_ALL",
  }).ok, false);
});

test("hex signature comparison rejects malformed and mismatched values", () => {
  assert.equal(safeEqualHex("a".repeat(64), "a".repeat(64)), true);
  assert.equal(safeEqualHex("a".repeat(64), "b".repeat(64)), false);
  assert.equal(safeEqualHex("not-a-signature", "a".repeat(64)), false);
});

test("request body reader stops at the configured byte limit", async () => {
  const oversized = new Request("https://worker.example/v1/dispatch", { method: "POST", body: "12345" });
  const rejected = await readRequestBodyLimited(oversized, 4);
  assert.deepEqual(rejected, { ok: false, reason: "request_too_large" });
  const bounded = new Request("https://worker.example/v1/dispatch", { method: "POST", body: "1234" });
  const accepted = await readRequestBodyLimited(bounded, 4);
  assert.equal(accepted.ok, true);
  assert.equal(accepted.rawBody, "1234");
});
