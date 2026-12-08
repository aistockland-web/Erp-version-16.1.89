"""Source contracts for the native Stockland Agent Workspace and guarded chat runtime."""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
REST = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-app.php"
APP = ROOT / "src" / "stockland-erp-app" / "assets" / "app.js"
CSS = ROOT / "src" / "stockland-erp-app" / "assets" / "app.css"
MIN_CSS = ROOT / "src" / "stockland-erp-app" / "assets" / "app.min.css"
ROLES = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-roles.php"


class AgentPlatformRoomContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.rest = REST.read_text(encoding="utf-8")
        cls.app = APP.read_text(encoding="utf-8")
        cls.css = CSS.read_text(encoding="utf-8")
        cls.min_css = MIN_CSS.read_text(encoding="utf-8")
        cls.roles = ROLES.read_text(encoding="utf-8")

    @staticmethod
    def route_block(source, route):
        marker = "'" + route + "'"
        index = source.index(marker)
        start = source.rfind("register_rest_route(", 0, index)
        end = source.find("register_rest_route(", index)
        return source[start:] if end < 0 else source[start:end]

    def test_configuration_and_chat_routes_use_separate_permissions(self):
        expected = {
            "/app/agent-platform/configuration": ("GET", "current_user_can( 'stockland_manage_settings' )"),
            "/app/agent-platform/agents": ("POST", "current_user_can( 'stockland_manage_settings' )"),
            "/app/agent-platform/evaluate": ("POST", "current_user_can( 'stockland_manage_settings' )"),
            "/app/agent-platform/available": ("GET", "Stockland_Authority::assert_profile()"),
            "/app/agent-platform/chat": ("POST", "Stockland_Authority::assert_profile()"),
        }
        for route, (method, permission) in expected.items():
            block = self.route_block(self.rest, route)
            self.assertRegex(block, r"'methods'\s*=>\s*'" + method + r"'")
            self.assertIn(permission, block)
        self.assertIn("'stockland_manage_settings'", self.roles)

    def test_server_only_openai_gateway_is_opt_in_and_bounded(self):
        self.assertIn("STOCKLAND_AGENT_OPENAI_API_KEY", self.rest)
        self.assertIn("STOCKLAND_AGENT_OPENAI_MODEL", self.rest)
        self.assertIn("STOCKLAND_AGENT_MODEL_CALLS_ENABLED", self.rest)
        self.assertIn("wp_safe_remote_post(", self.rest)
        self.assertIn("https://api.openai.com/v1/responses", self.rest)
        self.assertIn("'sslverify'           => true", self.rest)
        self.assertIn("'redirection'         => 0", self.rest)
        self.assertIn("'timeout'             => 20", self.rest)
        self.assertIn("'store'             => false", self.rest)
        self.assertIn("'max_output_tokens' => 700", self.rest)
        self.assertIn("'limit_response_size' => 131072", self.rest)
        self.assertIn("trusted wp-config constants or server environment values", self.rest)
        self.assertNotIn("update_option( 'STOCKLAND_AGENT_OPENAI_API_KEY'", self.rest)
        self.assertNotIn('name="api_key"', self.app.lower())
        self.assertNotIn('name="api_secret"', self.app.lower())

    def test_chat_is_role_scoped_read_only_stateless_and_private_data_guarded(self):
        chat = self.rest[self.rest.index("public function agent_platform_chat"):self.rest.index("public function settings()")]
        self.assertIn("Stockland_Authority::role()", self.rest)
        self.assertIn("'ACTIVE'", chat)
        self.assertIn("agent_platform_contains_private_identifiers", chat)
        self.assertIn("erp.retail.insights.read", chat)
        self.assertIn("erp.inventory.summary.read", chat)
        self.assertIn("$this->agent_insights", chat)
        self.assertIn("$this->agent_inventory_insights", chat)
        self.assertIn("unset( $insight_data['recent_sales'] )", chat)
        self.assertIn("'store'             => false", chat)
        self.assertIn("'conversation_persisted' => false", chat)
        self.assertIn("AGENT_QUERY", chat)
        self.assertNotIn("$_POST", chat)
        self.assertNotIn("$wpdb", chat)
        self.assertIn("tool.erp.generic_sql", self.rest)
        self.assertIn("tool.erp.business_posting", self.rest)

    def test_activation_stays_off_until_owner_gateway_and_matching_model_exist(self):
        validator = self.rest[self.rest.index("private function agent_platform_validate_agent_payload"):self.rest.index("public function agent_platform_save_agent")]
        self.assertIn("agent_activation_unavailable", validator)
        self.assertIn("$gateway['ready']", validator)
        self.assertIn("agent_activation_model_mismatch", validator)
        self.assertIn("array( 'DRAFT', 'SUSPENDED', 'RETIRED', 'ACTIVE' )", validator)
        self.assertIn("'execution_mode' => 'NATIVE_READ_ONLY_CHAT'", validator)

    def test_configuration_evaluation_does_not_call_a_model(self):
        evaluate_start = self.rest.index("public function agent_platform_evaluate")
        evaluate_end = self.rest.index("private function agent_platform_provider_config(")
        evaluate = self.rest[evaluate_start:evaluate_end]
        self.assertIn("CONFIGURATION_VALIDATION_ONLY", evaluate)
        self.assertIn("activation_allowed' => $activation_allowed", evaluate)
        self.assertIn("does not call a model", evaluate)

    def test_health_separates_optional_gateway_from_core_and_unapproved_routes(self):
        self.assertIn("core_erp_no_external_provider_dependency", self.rest)
        self.assertIn("optional_model_gateway_guard", self.rest)
        self.assertIn("no_unapproved_agent_route", self.rest)
        self.assertIn("agent_route_inventory", self.rest)
        self.assertIn("$checks['no_external_provider_runtime'] = empty( $core_external_hits )", self.rest)
        self.assertIn("$checks['no_advisor_runtime'] = empty( $unapproved_agent_routes )", self.rest)

    def test_frontend_has_first_class_workspace_and_compact_launcher(self):
        self.assertIn("button('agents','Agent Workspace',!!c.settings)", self.app)
        self.assertIn("function mountStocklandAgentWidget()", self.app)
        self.assertIn("loadStocklandAgentAvailability()", self.app)
        self.assertIn("api16('/app/agent-platform/available')", self.app)
        self.assertIn("api16('/app/agent-platform/chat'", self.app)
        self.assertIn("mountStocklandAgentWidget();", self.app)
        self.assertIn("Activate profile", self.app)
        self.assertNotIn("Live camera stream", self.app)
        self.assertNotIn("Record audio", self.app)
        self.assertNotIn("Live voice", self.app)
        self.assertIn(".sl-agent-widget", self.css)
        self.assertIn(".sl-agent-panel", self.min_css)


if __name__ == "__main__":
    unittest.main()
