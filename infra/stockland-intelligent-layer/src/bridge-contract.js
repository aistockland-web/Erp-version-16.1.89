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
