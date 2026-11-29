const encoder = new TextEncoder();

export const MAX_REQUEST_BYTES = 16 * 1024;
export const DEFAULT_MAX_SKEW_SECONDS = 300;

export function canonicalRequest({
  method,
  pathname,
  timestamp,
  nonce,
  idempotencyKey,
  bodyHash,
}) {
  return [
    String(method).toUpperCase(),
    pathname,
    timestamp,
    nonce,
    idempotencyKey,
    bodyHash,
  ].join("\n");
}

export function canonicalBridgeRequest({
  method,
  pathname,
  query,
  timestamp,
  nonce,
  idempotencyKey,
  bodyHash,
}) {
  return [
    String(method).toUpperCase(),
    pathname,
    query || "",
    timestamp,
    nonce,
    idempotencyKey,
    bodyHash,
  ].join("\n");
}

export async function sha256Hex(value) {
  const bytes = typeof value === "string" ? encoder.encode(value) : value;
  const digest = await crypto.subtle.digest("SHA-256", bytes);
  return bytesToHex(new Uint8Array(digest));
}

export async function signCanonicalRequest(secret, canonical) {
  if (typeof secret !== "string" || secret.length < 32) {
    throw new TypeError("HMAC secret must contain at least 32 characters.");
  }
  const key = await crypto.subtle.importKey(
    "raw",
    encoder.encode(secret),
    { name: "HMAC", hash: "SHA-256" },
    false,
    ["sign"],
  );
  const signature = await crypto.subtle.sign("HMAC", key, encoder.encode(canonical));
  return bytesToHex(new Uint8Array(signature));
}

export function safeEqualHex(left, right) {
  if (
    typeof left !== "string" ||
    typeof right !== "string" ||
    !/^[a-f0-9]{64}$/i.test(left) ||
    !/^[a-f0-9]{64}$/i.test(right)
  ) return false;

  const a = left.toLowerCase();
  const b = right.toLowerCase();
  let difference = 0;
  for (let i = 0; i < 64; i += 1) {
    difference |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return difference === 0;
}

export async function readRequestBodyLimited(request, maxBytes) {
  const stream = request.body;
  if (!stream) return { ok: true, rawBody: "" };

  const reader = stream.getReader();
  const chunks = [];
  let totalBytes = 0;

  try {
    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      totalBytes += value.byteLength;
      if (totalBytes > maxBytes) {
        await reader.cancel();
        return { ok: false, reason: "request_too_large" };
      }
      chunks.push(value);
    }
  } catch {
    return { ok: false, reason: "body_read_failed" };
  }

  const bytes = new Uint8Array(totalBytes);
  let offset = 0;
  for (const chunk of chunks) {
    bytes.set(chunk, offset);
    offset += chunk.byteLength;
  }

  try {
    return {
      ok: true,
      rawBody: new TextDecoder("utf-8", { fatal: true }).decode(bytes),
    };
  } catch {
    return { ok: false, reason: "invalid_utf8" };
  }
}

export async function verifySignedRequest(
  request,
  secret,
  {
    nowSeconds = Math.floor(Date.now() / 1000),
    maxSkewSeconds = DEFAULT_MAX_SKEW_SECONDS,
    rawBody: bodyOverride,
  } = {},
) {
  const timestamp = request.headers.get("x-stockland-timestamp") || "";
  const nonce = request.headers.get("x-stockland-nonce") || "";
  const idempotencyKey = request.headers.get("x-stockland-idempotency-key") || "";
  const suppliedSignature = request.headers.get("x-stockland-signature") || "";

  if (!/^[0-9]{10}$/.test(timestamp)) return { ok: false, reason: "invalid_timestamp" };
  const timestampSeconds = Number(timestamp);
  if (
    !Number.isSafeInteger(timestampSeconds) ||
    Math.abs(nowSeconds - timestampSeconds) > maxSkewSeconds
  ) return { ok: false, reason: "timestamp_expired" };
  if (!/^[A-Za-z0-9_-]{16,128}$/.test(nonce)) return { ok: false, reason: "invalid_nonce" };
  if (!/^[A-Za-z0-9._:-]{8,128}$/.test(idempotencyKey)) {
    return { ok: false, reason: "invalid_idempotency_key" };
  }

  const url = new URL(request.url);
  if (url.search) return { ok: false, reason: "query_not_allowed" };

  const rawBody = typeof bodyOverride === "string" ? bodyOverride : await request.clone().text();
  const bodyHash = await sha256Hex(rawBody);
  const canonical = canonicalRequest({
    method: request.method,
    pathname: url.pathname,
    timestamp,
    nonce,
    idempotencyKey,
    bodyHash,
  });

  let expectedSignature;
  try {
    expectedSignature = await signCanonicalRequest(secret, canonical);
  } catch {
    return { ok: false, reason: "signature_configuration_error" };
  }

  if (!safeEqualHex(suppliedSignature, expectedSignature)) {
    return { ok: false, reason: "signature_mismatch" };
  }

  return { ok: true, timestampSeconds, nonce, idempotencyKey, bodyHash, rawBody };
}

export function validateDispatchPayload(value) {
  if (!value || typeof value !== "object" || Array.isArray(value)) {
    return { ok: false, reason: "invalid_json_object" };
  }
  const keys = Object.keys(value).sort();
  if (keys.join(",") !== "erp_job_id,operation") {
    return { ok: false, reason: "unexpected_or_missing_fields" };
  }
  if (
    typeof value.erp_job_id !== "string" ||
    !/^[A-Za-z0-9_-]{1,64}$/.test(value.erp_job_id)
  ) return { ok: false, reason: "invalid_erp_job_id" };

  const allowedOperations = new Set([
    "INTAKE_VALIDATE",
    "ERP_REPORT_READ",
    "RECONCILIATION_SCAN",
  ]);
  if (!allowedOperations.has(value.operation)) {
    return { ok: false, reason: "operation_not_allowed" };
  }

  return {
    ok: true,
    data: { erp_job_id: value.erp_job_id, operation: value.operation },
  };
}

export function buildInsightsUrl(baseUrl) {
  const base = new URL(baseUrl);
  if (
    base.protocol !== "https:" ||
    base.username ||
    base.password ||
    base.search ||
    base.hash
  ) {
    throw new TypeError("ERP bridge base URL must be a clean HTTPS URL.");
  }

  const rootPath = base.pathname.replace(/\/+$/, "");
  const endpoint = new URL(
    rootPath + "/wp-json/stockland/v16/agent/insights",
    base.origin,
  );
  endpoint.searchParams.set("period", "7d");
  return endpoint.toString();
}

export function isSafeInsightsPayload(value) {
  if (!value || typeof value !== "object" || Array.isArray(value)) return false;

  const allowed = [
    "agent_contract",
    "branches",
    "categories",
    "filters",
    "generated_at",
    "range",
    "source",
    "trend",
  ];
  if (Object.keys(value).some((key) => !allowed.includes(key))) return false;
  if (
    !value.agent_contract ||
    value.agent_contract.version !== 1 ||
    value.agent_contract.mode !== "READ_ONLY_AGGREGATES" ||
    value.agent_contract.source !== "CLOSED_RETAIL_SALES_ONLY" ||
    !Array.isArray(value.trend) ||
    !Array.isArray(value.categories) ||
    !Array.isArray(value.branches) ||
    !value.range ||
    !value.filters ||
    typeof value.generated_at !== "string" ||
    value.source !== "CLOSED_RETAIL_SALES_ONLY"
  ) return false;

  if (
    value.trend.length > 31 ||
    value.categories.length > 8 ||
    value.branches.length > 12
  ) return false;

  const finiteValues = [
    ...value.trend.map((row) => row?.sales),
    ...value.categories.map((row) => row?.sales),
    ...value.branches.map((row) => row?.sales),
  ];
  if (finiteValues.some((number) => typeof number !== "number" || !Number.isFinite(number))) {
    return false;
  }

  if (
    value.trend.some((row) => typeof row?.date !== "string") ||
    value.categories.some((row) => typeof row?.category !== "string") ||
    value.branches.some((row) =>
      !Number.isSafeInteger(row?.location_id) ||
      typeof row?.location_name !== "string"
    )
  ) return false;

  return true;
}

function bytesToHex(bytes) {
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
}
