#!/usr/bin/env python3
"""Static contract checks for the additive, read-only Stockland agent bridge."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-app.php"
ROLE_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-roles.php"
WORKFLOW_SOURCE = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "workflow.js"


class AgentBridgeContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = SOURCE.read_text(encoding="utf-8")
        cls.roles = ROLE_SOURCE.read_text(encoding="utf-8")
        cls.workflow = WORKFLOW_SOURCE.read_text(encoding="utf-8")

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

    def test_no_agent_mutation_route_is_added(self):
        routes = re.findall(r"register_rest_route\(\s*'stockland/v16'\s*,\s*'(/agent/[^']+)'", self.source)
        self.assertEqual(routes, ["/agent/insights"])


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


if __name__ == "__main__":
    unittest.main()
