#!/usr/bin/env python3
"""Static contract checks for the additive, read-only Stockland agent bridge."""
from pathlib import Path
import json
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-app.php"
ROLE_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-roles.php"
WORKFLOW_SOURCE = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "workflow.js"
SECURITY_SOURCE = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "security.js"
IMPORT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-import-v16.php"
RECEIPT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-receipts.php"
ACCOUNTING_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-accounting.php"
INVENTORY_CONTRACT = ROOT / "infra" / "stockland-intelligent-layer" / "contracts" / "inventory-summary-read.v1.json"
INVENTORY_MIGRATION = ROOT / "infra" / "stockland-intelligent-layer" / "migrations" / "0003_inventory_summary_read.sql"


class AgentBridgeContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = SOURCE.read_text(encoding="utf-8")
        cls.roles = ROLE_SOURCE.read_text(encoding="utf-8")
        cls.workflow = WORKFLOW_SOURCE.read_text(encoding="utf-8")
        cls.security = SECURITY_SOURCE.read_text(encoding="utf-8")
        cls.imports = IMPORT_SOURCE.read_text(encoding="utf-8")
        cls.receipts = RECEIPT_SOURCE.read_text(encoding="utf-8")
        cls.accounting = ACCOUNTING_SOURCE.read_text(encoding="utf-8")
        cls.inventory_contract = json.loads(INVENTORY_CONTRACT.read_text(encoding="utf-8"))
        cls.inventory_migration = INVENTORY_MIGRATION.read_text(encoding="utf-8")

    def test_route_is_get_only_and_uses_a_dedicated_capability(self):
        self.assertIn("'/agent/insights'", self.source)
        route_at = self.source.index("'/agent/insights'")
        route = self.source[route_at:route_at + 1100]
        self.assertRegex(route, r"'methods'\s*=>\s*'GET'")
        self.assertIn("array( $this, 'agent_insights' )", route)
        self.assertIn("array( $this, 'can_use_agent_bridge' )", route)
        self.assertNotRegex(route, r"'methods'\s*=>\s*'POST'")

    def test_bridge_requires_active_profile_and_explicit_custom_capability(self):
        start = self.source.index("public function can_use_agent_bridge( $request )")
        end = self.source.index("public function agent_insights(", start)
        method = self.source[start:end]
        self.assertIn("is_user_logged_in()", method)
        self.assertIn("current_user_can( 'stockland_use_agent_bridge' )", method)
        self.assertIn("Stockland_Authority::assert_profile()", method)
        self.assertIn("$this->verify_agent_bridge_signature( $request )", method)
        self.assertIn("hash_hmac( 'sha256'", self.source)
        self.assertIn("hash_equals( $expected_signature", self.source)
        self.assertIn("add_option( $nonce_option", self.source)
        self.assertIn("stockland_agent_nonce_", self.source)
        self.assertNotIn("manage_options", method)

    def test_response_uses_existing_scoped_dashboard_and_removes_sale_rows(self):
        start = self.source.index("public function agent_insights(")
        end = self.source.index("public function reports_summary(", start)
        method = self.source[start:end]
        self.assertIn("$this->dashboard_insights( $request )", method)
        self.assertIn("unset( $data['recent_sales'] )", method)
        self.assertIn("'mode'    => 'READ_ONLY_AGGREGATES'", method)
        self.assertIn("$data['source']       = 'CLOSED_RETAIL_SALES_ONLY';", method)
        self.assertIn("rest_ensure_response( $data )", method)

    def test_inventory_route_is_get_only_scoped_and_aggregate_only(self):
        route = self.route_block(self.source, "/agent/inventory-insights")
        self.assertRegex(route, r"'methods'\s*=>\s*'GET'")
        self.assertIn("array( $this, 'agent_inventory_insights' )", route)
        self.assertIn("array( $this, 'can_use_agent_bridge' )", route)
        start = self.source.index("public function agent_inventory_insights(")
        end = self.source.index("public function reports_summary(", start)
        method = self.source[start:end]
        self.assertIn("$this->scope_locations()", method)
        self.assertIn("$this->append_scope_filter( 'l.id'", method)
        self.assertIn("Stockland_DB::read_results", method)
        self.assertIn("READ_ONLY_AGGREGATES", method)
        self.assertIn("ERP_STOCK_LEDGER_RESERVATIONS_AND_IN_TRANSIT", method)
        self.assertNotIn("reports_summary(", method)
        self.assertNotIn("staff_user_id", method)
        self.assertNotIn("display_name", method)
        self.assertNotIn("recent_sales", method)

    def test_inventory_contract_is_read_only_and_excludes_row_level_data(self):
        contract = self.inventory_contract
        self.assertEqual(contract["operation"], "ERP_INVENTORY_SUMMARY_READ")
        self.assertEqual(contract["route"], "/wp-json/stockland/v16/agent/inventory-insights/")
        self.assertEqual(contract["side_effects"], "NONE")
        self.assertFalse(contract["approval_or_posting"])
        self.assertIn("sku", contract["response"]["forbidden_fields"])
        self.assertIn("employee", contract["response"]["forbidden_fields"])
        self.assertEqual(contract["runtime"], "WORDPRESS_ONLY_NOT_CONNECTED_TO_WORKER")
        self.assertFalse(contract["worker_dispatch"]["enabled"])
        self.assertIn("not accepted by Worker ingress", contract["worker_dispatch"]["reason"])
        self.assertEqual(contract["authorization"]["capability"], "stockland_use_agent_bridge")
        self.assertEqual(contract["authorization"]["scope"], "ACTIVE_BRANCH_OR_WAREHOUSE_ASSIGNMENTS_ONLY")
        self.assertEqual(contract["authorization"]["company_wide_roles_denied"], ["owner", "management", "auditor"])
        self.assertEqual(contract["authorization"]["allowed_query_parameters"], [])
        self.assertEqual(contract["response"]["catalog_count_total_semantics"], "GLOBAL_COUNT_ONCE")
        self.assertTrue(contract["response"]["no_row_level_data"])
        self.assertIn("operation IN ('ERP_REPORT_READ')", self.inventory_migration)
        self.assertNotIn("ERP_INVENTORY_SUMMARY_READ", self.inventory_migration)
        self.assertIn("workflow_requests_new", self.inventory_migration)
        self.assertIn("CREATE INDEX IF NOT EXISTS idx_workflow_requests_status_updated", self.inventory_migration)
        self.assertIn("CREATE INDEX IF NOT EXISTS idx_workflow_requests_updated_at", self.inventory_migration)

    def test_no_agent_mutation_route_is_added(self):
        routes = re.findall(r"register_rest_route\(\s*'stockland/v16'\s*,\s*'(/agent/[^']+)'", self.source)
        self.assertEqual(routes, ["/agent/insights", "/agent/inventory-insights"])

    def test_agent_bridge_rejects_company_wide_profiles_and_requires_active_assigned_primary_location(self):
        start = self.source.index("public function can_use_agent_bridge( $request )")
        end = self.source.index("public function agent_insights(", start)
        method = self.source[start:end]
        self.assertIn("Stockland_Authority::company_scope()", method)
        self.assertIn("Stockland_Authority::profile()", method)
        self.assertIn("Stockland_Authority::location_ids()", method)
        self.assertIn("branch_location_id", method)
        self.assertIn("Stockland_DB::read_var", method)
        self.assertIn("is_active=1", method)

    def test_inventory_route_rejects_all_query_filters(self):
        start = self.source.index("private function verify_agent_bridge_signature(")
        end = self.source.index("public function can_use_agent_bridge(", start)
        method = self.source[start:end]
        self.assertIn("agent/inventory-insights", method)
        self.assertIn("agent_bridge_query_not_allowed", method)
        self.assertIn("allowed_query_keys", method)
        self.assertRegex(method, r"\$route_path\s*=\s*untrailingslashit\( \$path \);")
        self.assertIn("preg_match( '#/agent/insights$#', $route_path )", method)
        self.assertIn("preg_match( '#/agent/inventory-insights$#', $route_path )", method)



    def test_agent_capability_is_not_granted_to_any_existing_role(self):
        self.assertNotIn("stockland_use_agent_bridge", self.roles)

    def test_workflow_bridge_retries_and_timeout_are_bounded(self):
        self.assertIn('retries: { limit: 2, delay: "10 seconds", backoff: "exponential" }', self.workflow)
        self.assertIn('timeout: "30 seconds"', self.workflow)
        self.assertIn("canonicalQueryString(requestUrl.searchParams)", self.workflow)

    def test_nonce_storage_uses_atomic_option_insert_and_bounded_cleanup(self):
        start = self.source.index("private function verify_agent_bridge_signature(")
        end = self.source.index("public function can_use_agent_bridge(", start)
        method = self.source[start:end]
        self.assertIn("DELETE FROM %i", method)
        self.assertIn("LIMIT 100", method)
        self.assertIn("CAST(option_value AS UNSIGNED)", method)
        self.assertIn("add_option( $nonce_option", method)
        self.assertIn("hash( 'sha256', $nonce )", method)


    @staticmethod
    def route_block(source, path):
        marker = f"'{path}'"
        route_position = source.index(marker)
        route_start = source.rfind("register_rest_route(", 0, route_position)
        route_end = source.find("register_rest_route(", route_position)
        if route_end < 0:
            route_end = len(source)
        return source[route_start:route_end]

    def test_daily_pos_preview_and_release_are_separate_and_branch_manager_only(self):
        preview = self.route_block(self.imports, "/import/daily-sales/preview")
        release = self.route_block(self.imports, "/import/daily-sales/commit")
        self.assertIn("daily_preview", preview)
        self.assertIn("capability_daily", preview)
        self.assertIn("daily_commit", release)
        self.assertIn("capability_daily_commit", release)
        self.assertIn("'import_type'        => 'DAILY_SALES'", self.imports)
        self.assertIn("stage_import_rows( $job_id, $staged, 'DAILY_SALES' )", self.imports)

        start = self.imports.index("public function capability_daily_commit(")
        end = self.imports.index("public function capability_job_cancel(", start)
        permission = self.imports[start:end]
        self.assertIn("Stockland_Authority::can_daily_commit()", permission)
        self.assertIn("Only an assigned Branch Manager may post", permission)

    def test_product_master_preview_and_commit_remain_a_separate_staging_path(self):
        preview = self.route_block(self.imports, "/import/products/preview")
        commit = self.route_block(self.imports, "/import/products/commit")
        self.assertIn("product_preview", preview)
        self.assertIn("capability_product", preview)
        self.assertIn("product_commit", commit)
        self.assertIn("capability_product", commit)
        self.assertIn("'import_type'        => 'PRODUCT_MASTER'", self.imports)
        self.assertIn("stage_import_rows( $job_id, $staged, 'PRODUCT_MASTER' )", self.imports)
        self.assertIn("WHERE id=%d AND import_type='PRODUCT_MASTER'", self.imports)
        for stock_field in ("initial_stock", "opening_stock", "stock_quantity", "quantity", "qty", "stock"):
            self.assertIn(stock_field, self.imports)

    def test_receiving_requires_the_approved_purchase_order_path(self):
        receive = self.route_block(
            self.accounting,
            r"/accounting/purchase-orders/(?P<id>\d+)/receive",
        )
        self.assertIn("purchase_order_receive", receive)
        self.assertIn("can_receive_external_purchase_order", receive)

        start = self.accounting.index("public function purchase_order_receive(")
        end = self.accounting.find("\n\tpublic function ", start + 1)
        if end < 0:
            end = len(self.accounting)
        receive_method = self.accounting[start:end]
        self.assertIn("Only an active Stockland Warehouse Manager", receive_method)
        self.assertIn("owner_approval_required", receive_method)
        self.assertIn("OWNER_APPROVED", receive_method)
        self.assertIn("PARTIALLY_RECEIVED", receive_method)
        self.assertIn("request_key", receive_method)

        for method_name in ("public function create_receipt(", "public function complete_receipt("):
            method_start = self.receipts.index(method_name)
            method_end = self.receipts.find("\n\tpublic function ", method_start + 1)
            if method_end < 0:
                method_end = self.receipts.find("\n\tprivate function ", method_start + 1)
            if method_end < 0:
                method_end = len(self.receipts)
            legacy_method = self.receipts[method_start:method_end]
            self.assertIn("purchase_order_required", legacy_method)
            self.assertIn("'status' => 409", legacy_method)

    def test_external_intake_and_inventory_remain_disconnected_at_worker_ingress(self):
        self.assertIn('const allowedOperations = new Set(["ERP_REPORT_READ"]);', self.security)
        for operation in ("INTAKE_VALIDATE", "ERP_INVENTORY_SUMMARY_READ", "RECONCILIATION_SCAN"):
            self.assertNotIn(f'"{operation}"', self.security)
        self.assertIn('if (operation !== "ERP_REPORT_READ")', self.workflow)
        for marker in ("ERP_INVENTORY_SUMMARY_READ", "buildInventoryInsightsUrl", "isSafeInventoryPayload", "inventory-insights"):
            self.assertNotIn(marker, self.workflow)
        self.assertIn('status: "WAITING_FOR_ERP_BRIDGE"', self.workflow)
        for route in ("/import/daily-sales", "/import/products", "/accounting/purchase-orders"):
            self.assertNotIn(route, self.workflow)


if __name__ == "__main__":
    unittest.main()
