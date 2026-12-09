from __future__ import annotations

import json
import pathlib
import subprocess
import sys
import tomllib
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[2]


class CodexConfigurationTests(unittest.TestCase):
    def test_project_configuration_and_profiles(self) -> None:
        result = subprocess.run(
            [sys.executable, str(ROOT / "scripts/codespaces/validate_codex_config.py")],
            cwd=ROOT, capture_output=True, text=True, check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("one configured CLI thread", result.stdout)

    def test_devcontainer_does_not_prescribe_machine_capacity(self) -> None:
        config = json.loads((ROOT / ".devcontainer/devcontainer.json").read_text())
        self.assertNotIn("hostRequirements", config)
        self.assertEqual(config["name"], "Stockland Ethiopia ERP — engineering environment")

    def test_stockland_delivery_skill_is_present(self) -> None:
        skill = (ROOT / ".agents/skills/stockland-erp-delivery/SKILL.md").read_text()
        self.assertTrue(skill.startswith("---\nname: stockland-erp-delivery\n"))
        self.assertIn("16.2.18", skill)
        self.assertIn("platform-independent", skill)
        self.assertIn("Branch Manager", skill)

    def test_copilot_free_extensions_are_configured(self) -> None:
        config = json.loads((ROOT / ".devcontainer/devcontainer.json").read_text())
        extensions = config["customizations"]["vscode"]["extensions"]
        self.assertIn("GitHub.copilot", extensions)
        self.assertIn("GitHub.copilot-chat", extensions)

    def test_pinned_optional_superpowers_and_no_external_mcp_or_credentials(self) -> None:
        config = tomllib.loads((ROOT / ".codex/config.toml").read_text())
        self.assertEqual(config["plugins"], {"superpowers@stockland-codex": {"enabled": True}})
        self.assertNotIn("mcp_servers", config)
        self.assertEqual(config["agents"]["max_concurrent_threads_per_session"], 1)
        marketplace = json.loads((ROOT / ".agents/plugins/marketplace.json").read_text())
        self.assertEqual(marketplace["name"], "stockland-codex")
        plugin = next(item for item in marketplace["plugins"] if item["name"] == "superpowers")
        self.assertEqual(plugin["source"]["url"], "https://github.com/obra/superpowers")
        self.assertEqual(plugin["source"]["sha"], "22f0b463e7a5e579904dd6211a520321035526f7")
        self.assertEqual(plugin["policy"], {"installation": "AVAILABLE", "authentication": "ON_INSTALL"})


if __name__ == "__main__":
    unittest.main()
