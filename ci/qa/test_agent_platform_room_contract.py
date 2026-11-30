"""Static contract checks for the ERP-native Agent Configuration Room."""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
REST = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-app.php"
APP = ROOT / "src" / "stockland-erp-app" / "assets" / "app.js"
ROLES = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-roles.php"


class AgentPlatformRoomContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.rest = REST.read_text(encoding="utf-8")
        cls.app = APP.read_text(encoding="utf-8")
        cls.roles = ROLES.read_text(encoding="utf-8")

    @staticmethod
    def route_block(source, route):
        marker = "'" + route + "'"
        index = source.index(marker)
        start = source.rfind("register_rest_route(", 0, index)
        end = source.find("register_rest_route(", index)
        return source[start:] if end < 0 else source[start:end]

    def test_configuration_routes_use_existing_owner_management_capability(self):
        expected = {
            "/app/agent-platform/configuration": "GET",
            "/app/agent-platform/agents": "POST",
            "/app/agent-platform/evaluate": "POST",
        }
        for route, method in expected.items():
            block = self.route_block(self.rest, route)
            self.assertRegex(block, r"'methods'\s*=>\s*'" + method + r"'")
            self.assertIn("current_user_can( 'stockland_manage_settings' )", block)
        self.assertIn("'stockland_manage_settings'", self.roles)

    def test_unknown_fields_and_non_connected_capabilities_are_rejected(self):
        validator = self.rest[self.rest.index("private function agent_platform_validate_agent_payload"):self.rest.index("public function agent_platform_save_agent")]
        self.assertIn("$actual !== $expected_sorted", validator)
        self.assertIn("'erp.inventory.summary.read'", validator)
        self.assertIn("'erp.inventory.summary.read'", self.rest)
        self.assertIn("agent_config_capability_not_available", validator)
        self.assertIn("PLANNED_NOT_CONNECTED", self.rest)
        self.assertIn("CONTRACT_ONLY_DISABLED", self.rest)

    def test_activation_provider_secrets_and_arbitrary_execution_stay_disabled(self):
        validator = self.rest[self.rest.index("private function agent_platform_validate_agent_payload"):self.rest.index("public function agent_platform_save_agent")]
        self.assertIn("agent_activation_unavailable", validator)
        self.assertIn("array( 'DRAFT', 'SUSPENDED', 'RETIRED' )", validator)
        self.assertIn("agent_config_secret_detected", validator)
        self.assertIn("CONFIGURATION_ONLY_NOT_EXECUTABLE", validator)
        self.assertIn("SOURCE_ONLY_NOT_DEPLOYED", self.rest)
        self.assertIn("model_calls_enabled", self.rest)

    def test_configuration_changes_and_validation_are_audited(self):
        save = self.rest[self.rest.index("public function agent_platform_save_agent"):self.rest.index("public function agent_platform_evaluate")]
        evaluate = self.rest[self.rest.index("public function agent_platform_evaluate"):self.rest.index("public function settings()")]
        self.assertIn("Stockland_Audit::log", save)
        self.assertIn("AGENT_CONFIG_CREATE", save)
        self.assertIn("AGENT_CONFIG_UPDATE", save)
        self.assertIn("Stockland_Audit::log", evaluate)
        self.assertIn("AGENT_CONFIG_EVALUATE", evaluate)
        self.assertIn("CONFIGURATION_VALIDATION_ONLY", evaluate)
        self.assertIn("activation_allowed' => false", evaluate)

    def test_configuration_uses_existing_option_store_and_no_new_business_schema(self):
        self.assertIn("stockland_agent_platform_config_v1", self.rest)
        self.assertIn("update_option( $option_name, $next, false )", self.rest)
        self.assertIn("execution_mode' => 'CONFIGURATION_ONLY_NOT_EXECUTABLE'", self.rest)
        self.assertIn("SELECT GET_LOCK", self.rest)
        self.assertIn("SELECT RELEASE_LOCK", self.rest)

    def test_native_pwa_contains_management_configuration_room(self):
        self.assertIn("['agents','Agent Configuration Room',!!c.settings]", self.app)
        self.assertIn("case'agents':b=agentPlatformPage();break;", self.app)
        self.assertIn("&&!state.agentPlatformError", self.app)
        self.assertIn("function agentPlatformPage()", self.app)
        self.assertIn("function bindAgentPlatform()", self.app)
        self.assertIn("function saveAgentConfiguration(", self.app)
        self.assertIn("function validateAgentConfiguration(", self.app)
        self.assertIn("api16('/app/agent-platform/configuration')", self.app)
        self.assertIn("api16('/app/agent-platform/agents'", self.app)
        self.assertIn("api16('/app/agent-platform/evaluate'", self.app)
        self.assertIn("Inventory aggregate summary", self.app)
        self.assertIn("retail insights and branch-scoped inventory summary read capabilities are assignable", self.app)

    def test_no_provider_secret_fields_or_activation_control_are_exposed(self):
        self.assertIn("Model provider preference", self.app)
        self.assertNotIn('name="api_key"', self.app.lower())
        self.assertNotIn('name="api_secret"', self.app.lower())
        self.assertIn("Activate — unavailable", self.app)
        self.assertIn("Configuration validation receipt", self.app)
        self.assertIn("CONFIGURATION_ONLY_NOT_EXECUTABLE", self.app)


if __name__ == "__main__":
    unittest.main()
