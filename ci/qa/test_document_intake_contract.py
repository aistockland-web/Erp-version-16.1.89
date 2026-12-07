#!/usr/bin/env python3
"""Regression tests for ERP-native document upload, validation and staging."""

import json
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
CONTRACT = ROOT / "infra" / "stockland-intelligent-layer" / "contracts" / "document-intake.v1.json"
IMPORT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-import-v16.php"
RECEIPT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-receipts.php"
ACCOUNTING_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-accounting.php"
VAULT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-hr-private-vault.php"
TEXT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-hr-document-text.php"
CSV_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-csv.php"
XLSX_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "class-stockland-xlsx.php"
WORKER_SECURITY = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "security.js"
WORKER_WORKFLOW = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "workflow.js"
BACKUP_RESTORE_SOURCE = ROOT / "scripts" / "release" / "backup_restore_check.sh"
VAULT_RECOVERY_SOURCE = ROOT / "ci" / "qa" / "private_vault_backup_restore.php"
MASTER_WORKFLOW_SOURCE = ROOT / ".github" / "workflows" / "master-installer-wordpress-verify.yml"


class DocumentIntakeContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.contract = json.loads(CONTRACT.read_text(encoding="utf-8"))
        cls.imports = IMPORT_SOURCE.read_text(encoding="utf-8")
        cls.receipts = RECEIPT_SOURCE.read_text(encoding="utf-8")
        cls.accounting = ACCOUNTING_SOURCE.read_text(encoding="utf-8")
        cls.vault = VAULT_SOURCE.read_text(encoding="utf-8")
        cls.text = TEXT_SOURCE.read_text(encoding="utf-8")
        cls.csv = CSV_SOURCE.read_text(encoding="utf-8")
        cls.xlsx = XLSX_SOURCE.read_text(encoding="utf-8")
        cls.worker_security = WORKER_SECURITY.read_text(encoding="utf-8")
        cls.worker_workflow = WORKER_WORKFLOW.read_text(encoding="utf-8")
        cls.backup_restore = BACKUP_RESTORE_SOURCE.read_text(encoding="utf-8")
        cls.vault_recovery = VAULT_RECOVERY_SOURCE.read_text(encoding="utf-8")
        cls.master_workflow = MASTER_WORKFLOW_SOURCE.read_text(encoding="utf-8")

    @staticmethod
    def route_block(source, path):
        marker = "'" + path + "'"
        position = source.index(marker)
        start = source.rfind("register_rest_route(", 0, position)
        end = source.find("register_rest_route(", position)
        if end < 0:
            end = len(source)
        if start < 0:
            raise AssertionError("Route registration was not found for " + path)
        return source[start:end]

    def test_native_erp_intake_is_available_without_external_dependencies(self):
        self.assertEqual("stockland.document-intake", self.contract["contract_id"])
        self.assertEqual("16.2.18", self.contract["product_version"])
        self.assertTrue(self.contract["enabled"])
        self.assertEqual(
            "ERP_NATIVE_UPLOAD_AND_STAGING_AVAILABLE_OPTIONAL_CONNECTORS_NOT_REQUIRED",
            self.contract["status"],
        )
        architecture = self.contract["architecture"]
        self.assertEqual("WORDPRESS_PHP_MYSQL", architecture["system_of_record"])
        self.assertTrue(architecture["core_workflows_independent_of_external_services"])
        self.assertEqual([], architecture["required_external_services"])
        self.assertTrue(architecture["external_orchestration_is_optional"])

        for connector in self.contract["optional_source_connectors"].values():
            self.assertFalse(connector["enabled"])
            self.assertFalse(connector["required_for_core_erp"])
            self.assertFalse(connector["absence_blocks_native_upload_or_staging"])

    def test_daily_pos_uses_existing_authenticated_csv_xlsx_preview_and_branch_manager_release(self):
        daily = self.contract["native_erp_workflows"]["daily_pos"]
        preview = self.route_block(self.imports, "/import/daily-sales/preview")
        release = self.route_block(self.imports, "/import/daily-sales/commit")

        self.assertIn("/wp-json/stockland/v16/import/daily-sales/preview", daily["preview_route"])
        self.assertEqual(["CSV", "XLSX"], daily["format"])
        self.assertIn("'methods'             => 'POST'", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_daily' )", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_daily_commit' )", release)
        self.assertIn("Stockland_Authority::can_daily_commit()", self.imports)
        self.assertIn("Stockland_CSV", self.imports)
        self.assertIn("Stockland_XLSX", self.imports)
        self.assertIn("hash_file( 'sha256'", self.imports)
        self.assertIn("'import_type'        => 'DAILY_SALES'", self.imports)
        self.assertIn("'source_sha256'      => $hash", self.imports)
        self.assertIn("stage_import_rows( $job_id, $staged, 'DAILY_SALES' )", self.imports)
        self.assertIn("Upload never counts as approval", self.imports)
        self.assertEqual("ASSIGNED_BRANCH_MANAGER_ONLY", daily["final_release_authority"])
        self.assertFalse(daily["preview_or_upload_posts_sales"])
        self.assertEqual("stock_import_jobs", daily["staging_table"])
        self.assertEqual("stock_import_rows", daily["staging_rows_table"])

    def test_product_master_has_its_own_xlsx_mapping_staging_and_commit_authority(self):
        product = self.contract["native_erp_workflows"]["product_master"]
        preview = self.route_block(self.imports, "/import/products/preview")
        commit = self.route_block(self.imports, "/import/products/commit")

        self.assertEqual(["XLSX"], product["format"])
        self.assertIn("'permission_callback' => array( $this, 'capability_product' )", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_product' )", commit)
        self.assertIn("Stockland_XLSX", self.imports)
        self.assertIn("hash_file( 'sha256'", self.imports)
        self.assertIn("'import_type'        => 'PRODUCT_MASTER'", self.imports)
        self.assertIn("'source_sha256'      => $hash", self.imports)
        self.assertIn("stage_import_rows( $job_id, $staged, 'PRODUCT_MASTER' )", self.imports)
        self.assertIn("Quantity field", self.imports)
        self.assertIn("not permitted in Product Master import", self.imports)
        self.assertFalse(product["physical_stock_or_quantity_fields_allowed"])
        self.assertEqual("EXISTING_MANAGEMENT_OWNER_AUTHORITY", product["commit_authority"])
        self.assertEqual("WAREHOUSE_RECEIVING", product["physical_stock_owner"])

    def test_receiving_remains_the_separate_purchase_order_approval_workflow(self):
        receiving = self.contract["native_erp_workflows"]["receiving"]
        receive_route = self.route_block(
            self.accounting,
            r"/accounting/purchase-orders/(?P<id>\d+)/receive",
        )
        start = self.accounting.index("public function purchase_order_receive(")
        end = self.accounting.find("\n\tpublic function ", start + 1)
        if end < 0:
            end = len(self.accounting)
        receive_method = self.accounting[start:end]

        self.assertIn("purchase_order_receive", receive_route)
        self.assertIn("can_receive_external_purchase_order", receive_route)
        self.assertIn("Only an active Stockland Warehouse Manager", receive_method)
        self.assertIn("OWNER_APPROVED", self.accounting)
        self.assertIn("owner_approval_required", self.accounting)
        self.assertIn("Only an active Stockland Management profile", self.accounting)
        self.assertTrue(receiving["requires_owner_approved_purchase_order"])
        self.assertEqual(
            [
                "ACTIVE_STOCKLAND_MANAGEMENT_PROFILE",
                "SEPARATE_OWNER_APPROVAL_BY_A_DIFFERENT_USER",
                "ACTIVE_STOCKLAND_WAREHOUSE_MANAGER",
            ],
            [
                receiving["purchase_order_entry_authority"],
                receiving["approval_authority"],
                receiving["receive_authority"],
            ],
        )
        self.assertFalse(receiving["external_or_model_receive_action_allowed"])
        self.assertIn("purchase_order_required", self.receipts)
        self.assertIn("'status' => 409", self.receipts)

    def test_private_hr_storage_is_native_to_the_erp_deployment(self):
        vault = self.contract["private_document_storage"]
        self.assertIn("Stockland_HR_Private_Vault", self.vault)
        self.assertIn("FORMAT_MAGIC_V2", self.vault)
        self.assertIn("'aes-256-gcm'", self.vault)
        self.assertIn("STOCKLAND_PRIVATE_VAULT_KEYRING", self.vault)
        self.assertIn("STOCKLAND_PRIVATE_VAULT_ACTIVE_KEY_ID", self.vault)
        self.assertIn("STOCKLAND_PRIVATE_VAULT_DIR", self.vault)
        self.assertIn("realpath( ABSPATH )", self.vault)
        self.assertIn("realpath( $document_root )", self.vault)
        self.assertIn("self::write_atomic", self.vault)
        self.assertIn("chmod( $real, 0700 )", self.vault)
        self.assertIn("chmod( $path, 0600 )", self.vault)
        self.assertIn("hash( 'sha256', $plain )", self.vault)
        self.assertIn("rotate_file_key", self.vault)
        self.assertFalse(vault["requires_separate_server_or_storage_provider"])
        self.assertEqual("AES-256-GCM_V1_AND_V2_KEY_ID_BOUND_ENVELOPES", vault["encryption"])
        self.assertEqual("0700", vault["directory_permissions"])
        self.assertEqual("0600", vault["encrypted_file_permissions"])
        self.assertEqual(10485760, vault["upload_limit_bytes"])
        self.assertIn("BACKUP_THE_PRIVATE_VAULT", vault["recovery_requirement"])

    def test_native_document_extraction_claims_only_supported_formats(self):
        processing = self.contract["document_processing"]
        self.assertIn("class Stockland_CSV", self.csv)
        self.assertIn("class Stockland_XLSX", self.xlsx)
        self.assertIn("class Stockland_HR_Document_Text", self.text)
        self.assertIn("public static function extract(", self.text)
        self.assertIn("docx_supported", self.text)
        self.assertIn("LIBXML_NONET", self.text)
        self.assertTrue(processing["csv_and_xlsx"]["extraction_and_business_validation_are_native"])
        self.assertIn("DOCX_TEXT_EXTRACTION", processing["docx_and_txt"]["supported_operations"])
        self.assertIn("TXT_UTF8_TEXT_EXTRACTION", processing["docx_and_txt"]["supported_operations"])
        self.assertFalse(processing["pdf_and_images"]["general_text_extraction_or_ocr_implemented"])
        self.assertTrue(processing["pdf_and_images"]["private_hr_vault_storage_supported"])

    def test_worker_intake_remains_disabled_and_never_receives_documents_or_business_data(self):
        dispatch = self.contract["worker_dispatch"]
        self.assertFalse(dispatch["enabled"])
        self.assertEqual("ERP_REPORT_READ", dispatch["connected_operations"][0])
        self.assertEqual(["erp_job_id", "operation"], dispatch["payload_fields_if_ever_used"])
        self.assertFalse(dispatch["file_content_allowed"])
        self.assertFalse(dispatch["source_metadata_allowed"])
        self.assertFalse(dispatch["may_call_wordpress_import_routes"])
        self.assertFalse(dispatch["may_call_business_posting_routes"])
        self.assertFalse(dispatch["may_access_mysql"])
        self.assertFalse(dispatch["generic_sql_or_crud_endpoint"])
        self.assertIn('const allowedOperations = new Set(["ERP_REPORT_READ"]);', self.worker_security)
        self.assertIn('keys.join(",") !== "erp_job_id,operation"', self.worker_security)
        self.assertIn('if (operation !== "ERP_REPORT_READ")', self.worker_workflow)
        for forbidden in ("INTAKE_VALIDATE", "ERP_INVENTORY_SUMMARY_READ", "RECONCILIATION_SCAN"):
            self.assertNotIn(f'"{forbidden}"', self.worker_security)

    def test_external_processing_and_d1_are_excluded(self):
        handling = self.contract["external_data_handling"]
        self.assertFalse(handling["attachment_bytes_to_worker"])
        self.assertFalse(handling["attachment_bytes_to_d1"])
        self.assertFalse(handling["document_content_to_model_prompts"])
        self.assertFalse(handling["document_content_to_execution_logs"])
        self.assertFalse(handling["pii_to_external_orchestration"])
        self.assertFalse(handling["d1_may_store_erp_business_records_or_pii"])
        self.assertTrue(handling["erp_controlled_import_hash_and_row_metadata_stays_in_erp_mysql"])

    def test_authority_invariants_are_explicit(self):
        invariants = set(self.contract["human_authority_invariants"])
        self.assertIn("UPLOAD_OR_PREVIEW_IS_NOT_APPROVAL_OR_POSTING", invariants)
        self.assertIn("ASSIGNED_BRANCH_MANAGER_IS_FINAL_AND_SOLE_DAILY_POS_RELEASE_APPROVER", invariants)
        self.assertIn("PRODUCT_MASTER_COMMIT_RETAINS_EXISTING_MANAGEMENT_OWNER_AUTHORITY", invariants)
        self.assertIn("RECEIVING_REQUIRES_MANAGEMENT_ENTRY_SEPARATE_OWNER_APPROVAL_AND_WAREHOUSE_MANAGER_ACCEPTANCE", invariants)
        self.assertIn("NO_EXTERNAL_CONNECTOR_OR_AGENT_CAN_RELEASE_POS_COMMIT_PRODUCT_MASTER_OR_RECEIVE_STOCK", invariants)

    def test_private_hr_vault_ciphertext_and_separate_key_backup_are_restorable(self):
        vault = self.contract["private_document_storage"]
        self.assertIn("BACKUP_ENCRYPTED_VAULT_CIPHERTEXT", vault["recovery_verification"])
        self.assertIn("SEPARATE_PROTECTED_RECOVERABLE_BACKUP", vault["keyring_backup_policy"])
        self.assertIn("STOCKLAND_PRIVATE_VAULT_DIR", self.backup_restore)
        self.assertIn("STOCKLAND_QA_VAULT_KEY_BACKUP", self.backup_restore)
        self.assertIn("RUNNER_TEMP", self.backup_restore)
        self.assertIn("tar -czf", self.backup_restore)
        self.assertIn("tar -xzf", self.backup_restore)
        self.assertIn("wp_site config delete STOCKLAND_PRIVATE_VAULT_KEY", self.backup_restore)
        self.assertIn("STOCKLAND_QA_VAULT_MODE=expect-missing-key", self.backup_restore)
        self.assertIn("STOCKLAND_QA_VAULT_MODE=verify", self.backup_restore)
        self.assertIn("PRIVATE HR VAULT BACKUP/RESTORE RESULT: PASS", self.backup_restore)
        cleanup_target = self.backup_restore.index('QA_VAULT_REAL="$EXPECTED_QA_VAULT"')
        fixture_create = self.backup_restore.index("STOCKLAND_QA_VAULT_MODE=create")
        self.assertLess(cleanup_target, fixture_create)
        self.assertIn("partial fixture", self.backup_restore.lower())

        self.assertIn("Stockland_HR_Private_Vault::store_content", self.vault_recovery)
        self.assertIn("Stockland_HR_Private_Vault::resolve", self.vault_recovery)
        self.assertIn("Stockland_HR_Private_Vault::delete", self.vault_recovery)
        self.assertIn("hr_private_vault_key_missing", self.vault_recovery)
        self.assertIn("AES-256-GCM-v2", self.vault_recovery)
        self.assertIn("Synthetic data only", self.vault_recovery)
        self.assertIn("sha256", self.vault_recovery)
        self.assertNotIn("STOCKLAND_AGENT_BRIDGE_SECRET", self.vault_recovery)
        self.assertNotIn("google_drive", self.vault_recovery.lower())
        self.assertNotIn("gmail", self.vault_recovery.lower())

        self.assertIn("Configure disposable private HR vault and isolated recovery key", self.master_workflow)
        self.assertIn("STOCKLAND_PRIVATE_VAULT_DIR: ${{ runner.temp }}/stockland-private-vault-qa", self.master_workflow)
        self.assertIn("STOCKLAND_QA_VAULT_KEY_BACKUP: ${{ runner.temp }}/stockland-private-vault-keyring-qa.txt", self.master_workflow)
        self.assertIn('grep -q "PRIVATE HR VAULT BACKUP/RESTORE RESULT: PASS"', self.master_workflow)
        self.assertIn("private_vault_backup_restore.php", self.backup_restore)
        self.assertIn("stockland-private-vault-keyring-qa.txt", self.master_workflow)
        evidence_start = self.master_workflow.index("- name: Upload evidence")
        evidence_end = self.master_workflow.index("folder-agent-contract:", evidence_start)
        evidence_step = self.master_workflow[evidence_start:evidence_end]
        self.assertIn("private-hr-vault.tar.gz", evidence_step)
        self.assertNotIn("private-vault-keyring-qa.txt", evidence_step)


if __name__ == "__main__":
    unittest.main()
