#!/usr/bin/env python3
"""Contract tests for the one-pack 16.2.18 Agent/Technology source bundle."""
from __future__ import annotations

import importlib.util
import json
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
BUILDER_PATH = ROOT / "scripts" / "release" / "build_master_installer.py"
SPEC = importlib.util.spec_from_file_location("stockland_installer_builder", BUILDER_PATH)
assert SPEC and SPEC.loader
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)

PREFIX = BUILDER.WORKER_BUNDLE_PREFIX + "/"


class IntelligentLayerInstallerContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.files = BUILDER.collect()
        cls.bundle = {
            path.removeprefix(PREFIX): payload
            for path, payload in cls.files.items()
            if path.startswith(PREFIX)
        }

    def test_complete_worker_and_workflow_source_is_in_one_plugin_archive(self) -> None:
        required = {
            "README.md",
            "package.json",
            "package-lock.json",
            "wrangler.jsonc",
            "src/index.js",
            "src/security.js",
            "src/workflow.js",
            "src/retention.js",
            "migrations/0001_agent_execution.sql",
            "migrations/0002_agent_execution_retention.sql",
            "migrations/0003_inventory_summary_read.sql",
            "contracts/document-intake.v1.json",
            "contracts/inventory-summary-read.v1.json",
            "test/security.test.js",
            "test/retention.test.js",
        }
        self.assertTrue(required.issubset(self.bundle))
        self.assertGreaterEqual(len(self.bundle), len(required))

    def test_only_explicit_source_directories_are_bundled(self) -> None:
        allowed_top = {"README.md", "package.json", "package-lock.json", "wrangler.jsonc", "src", "migrations", "contracts", "test"}
        for path in self.bundle:
            self.assertIn(path.split("/", 1)[0], allowed_top)
            self.assertNotIn(".dev.vars", path)
            self.assertNotIn(".env", path)
            self.assertNotIn("node_modules", path)
            self.assertNotIn(".wrangler", path)
            self.assertNotIn(".git", path)

    def test_wrangler_template_is_inert_and_has_no_account_resource_id(self) -> None:
        config = json.loads(self.bundle["wrangler.jsonc"].decode("utf-8"))
        self.assertIs(config.get("workers_dev"), False)
        self.assertIs(config.get("preview_urls"), False)
        self.assertTrue(config.get("d1_databases"))
        for binding in config["d1_databases"]:
            self.assertEqual(binding.get("database_id"), "00000000-0000-0000-0000-000000000000")
        self.assertTrue(config.get("workflows"))
        self.assertEqual(config["workflows"][0]["default_retention"]["success_retention"], "1 day")
        self.assertEqual(config["workflows"][0]["default_retention"]["error_retention"], "3 days")

    def test_d1_schema_contains_only_opaque_execution_and_nonce_metadata(self) -> None:
        table_names: set[str] = set()
        columns: set[str] = set()
        for path, payload in self.bundle.items():
            if not path.startswith("migrations/") or not path.endswith(".sql"):
                continue
            sql = payload.decode("utf-8")
            for match in re.finditer(r"CREATE TABLE(?: IF NOT EXISTS)?\s+([a-z_]+)\s*\((.*?)\);", sql, re.I | re.S):
                table_names.add(match.group(1).lower())
                for line in match.group(2).splitlines():
                    column = re.match(r"\s*([a-z_]+)\s+(?:TEXT|INTEGER|REAL|BLOB)\b", line, re.I)
                    if column:
                        columns.add(column.group(1).lower())
        self.assertLessEqual(table_names, {"workflow_requests", "workflow_requests_new", "request_nonces"})
        self.assertIn("workflow_requests", table_names)
        self.assertIn("request_nonces", table_names)
        allowed_columns = {
            "idempotency_key", "erp_job_id", "operation", "request_hash",
            "workflow_instance_id", "status", "created_at", "updated_at",
            "nonce", "expires_at",
        }
        self.assertLessEqual(columns, allowed_columns)
        self.assertFalse(columns & {
            "sale_id", "sku", "product_id", "quantity", "amount", "currency",
            "journal_id", "payroll_id", "employee_id", "customer_id", "supplier_id",
            "payment_id", "payout_id", "personal_data",
        })

    def test_no_real_provider_or_platform_secret_is_embedded(self) -> None:
        secret_patterns = (
            re.compile(rb"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----"),
            re.compile(rb"\bgh[pousr]_[A-Za-z0-9]{30,}\b"),
            re.compile(rb"\bAKIA[0-9A-Z]{16}\b"),
            re.compile(rb"\bsk-[A-Za-z0-9_-]{24,}\b"),
        )
        for path, payload in self.bundle.items():
            for pattern in secret_patterns:
                self.assertIsNone(pattern.search(payload), f"possible credential in {path}")

    def test_worker_uses_only_two_live_read_operations_and_keeps_intake_disabled(self) -> None:
        workflow = self.bundle["src/workflow.js"].decode("utf-8")
        entry = self.bundle["src/index.js"].decode("utf-8")
        security = self.bundle["src/security.js"].decode("utf-8")
        self.assertIn("ERP_REPORT_READ", workflow)
        self.assertIn("ERP_INVENTORY_SUMMARY_READ", workflow)
        self.assertIn("WAITING_FOR_ERP_BRIDGE", workflow)

        allowlist_match = re.search(
            r"const allowedOperations = new Set\(\[(.*?)\]\);",
            security,
            re.S,
        )
        self.assertIsNotNone(allowlist_match)
        allowed_operations = set(re.findall(r'"([A-Z_]+)"', allowlist_match.group(1)))
        self.assertEqual(
            allowed_operations,
            {
                "INTAKE_VALIDATE",
                "ERP_REPORT_READ",
                "ERP_INVENTORY_SUMMARY_READ",
                "RECONCILIATION_SCAN",
            },
        )
        self.assertNotIn("INTAKE_VALIDATE", workflow)
        self.assertNotIn("RECONCILIATION_SCAN", workflow)
        self.assertIn(
            'if (operation !== "ERP_REPORT_READ" && !isInventoryRead)',
            workflow,
        )
        self.assertNotRegex(workflow + entry, r"(?i)\b(?:INSERT|UPDATE|DELETE)\s+INTO\s+wp_")
        self.assertNotIn("mysql.createConnection", workflow + entry)

    def test_package_is_private_source_not_a_direct_provider_client(self) -> None:
        package = json.loads(self.bundle["package.json"].decode("utf-8"))
        self.assertIs(package.get("private"), True)
        self.assertNotIn("dependencies", package)
        workflow = self.bundle["src/workflow.js"].decode("utf-8")
        self.assertNotIn("api.openai.com", workflow)
        self.assertNotIn("api.anthropic.com", workflow)


if __name__ == "__main__":
    unittest.main()
