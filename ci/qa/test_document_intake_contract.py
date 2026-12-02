#!/usr/bin/env python3
"""Fail-closed static contract tests for disabled document intake."""

import json
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
CONTRACT = ROOT / "infra" / "stockland-intelligent-layer" / "contracts" / "document-intake.v1.json"
IMPORT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-import-v16.php"
RECEIPT_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-receipts.php"
ACCOUNTING_SOURCE = ROOT / "src" / "stockland-erp-app" / "includes" / "rest" / "class-rest-accounting.php"
WORKER_SECURITY = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "security.js"
WORKER_WORKFLOW = ROOT / "infra" / "stockland-intelligent-layer" / "src" / "workflow.js"


class DocumentIntakeContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.contract = json.loads(CONTRACT.read_text(encoding="utf-8"))
        cls.imports = IMPORT_SOURCE.read_text(encoding="utf-8")
        cls.receipts = RECEIPT_SOURCE.read_text(encoding="utf-8")
        cls.accounting = ACCOUNTING_SOURCE.read_text(encoding="utf-8")
        cls.worker_security = WORKER_SECURITY.read_text(encoding="utf-8")
        cls.worker_workflow = WORKER_WORKFLOW.read_text(encoding="utf-8")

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

    def test_contract_is_disabled_and_connector_gated(self):
        self.assertEqual("stockland.document-intake", self.contract["contract_id"])
        self.assertEqual("16.2.18", self.contract["product_version"])
        self.assertFalse(self.contract["enabled"])
        self.assertEqual("CONTRACT_ONLY_NOT_ENABLED", self.contract["status"])
        self.assertEqual("NOT_CONFIGURED", self.contract["source_connectors"]["gmail"]["runtime_status"])
        self.assertEqual(
            "BLOCKED_NO_SUPPORTED_CONNECTOR",
            self.contract["source_connectors"]["google_drive"]["runtime_status"],
        )

    def test_connectors_are_read_only_and_scoped(self):
        connectors = self.contract["source_connectors"]
        self.assertEqual("READ_ONLY", connectors["gmail"]["access_mode"])
        self.assertEqual("OWNER_APPROVED_LABELS_ONLY", connectors["gmail"]["scope"])
        self.assertEqual("READ_ONLY", connectors["google_drive"]["access_mode"])
        self.assertEqual("OWNER_APPROVED_FOLDER_IDS_ONLY", connectors["google_drive"]["scope"])

        for connector in connectors.values():
            for operation in connector["allowed_operations"]:
                self.assertTrue(
                    operation.startswith(("LIST_", "READ_")),
                    "Non-read operation is allowed: " + operation,
                )
            for operation in connector["forbidden_operations"]:
                self.assertNotIn(operation, connector["allowed_operations"])

        self.assertIn("MARK_READ", connectors["gmail"]["forbidden_operations"])
        self.assertIn("MODIFY_LABELS", connectors["gmail"]["forbidden_operations"])
        self.assertIn("SEND", connectors["gmail"]["forbidden_operations"])
        self.assertIn("DOWNLOAD", connectors["google_drive"]["forbidden_operations"])
        self.assertIn("SHARE", connectors["google_drive"]["forbidden_operations"])

    def test_destination_must_be_explicitly_selected_by_authorized_user(self):
        selection = self.contract["destination_selection"]
        self.assertTrue(selection["required"])
        self.assertEqual("AUTHORIZED_ERP_USER", selection["selected_by"])
        self.assertTrue(selection["model_may_suggest"])
        self.assertFalse(selection["model_may_infer_or_select"])
        self.assertIsNone(selection["default_destination"])
        self.assertEqual(
            {"DAILY_SALES", "PRODUCT_MASTER", "RECEIVING"},
            set(selection["allowed_destinations"]),
        )
        self.assertEqual("REJECT_CLOSED", selection["missing_destination"])
        self.assertEqual("REJECT_CLOSED", selection["ambiguous_destination"])
        self.assertEqual("REJECT_CLOSED", selection["unsupported_destination"])
        self.assertTrue(selection["must_validate_active_user_and_location_scope"])

    def test_daily_sales_document_can_only_prepare_existing_preview(self):
        destination = self.contract["destinations"]["DAILY_SALES"]
        preview = self.route_block(self.imports, "/import/daily-sales/preview")
        release = self.route_block(self.imports, "/import/daily-sales/commit")

        self.assertIn(destination["preview_route"], "/wp-json/stockland/v16/import/daily-sales/preview")
        self.assertIn("'methods'             => 'POST'", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_daily' )", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_daily_commit' )", release)
        self.assertIn("Stockland_Authority::can_daily_commit()", self.imports)
        self.assertEqual("PREVIEW_ONLY", destination["external_action"])
        self.assertFalse(destination["external_release_allowed"])
        self.assertEqual("ASSIGNED_BRANCH_MANAGER_ONLY", destination["final_release_authority"])
        self.assertFalse(destination["upload_or_validation_is_release"])

    def test_product_master_remains_separate_and_cannot_set_stock(self):
        destination = self.contract["destinations"]["PRODUCT_MASTER"]
        preview = self.route_block(self.imports, "/import/products/preview")
        commit = self.route_block(self.imports, "/import/products/commit")

        self.assertIn("'permission_callback' => array( $this, 'capability_product' )", preview)
        self.assertIn("'permission_callback' => array( $this, 'capability_product' )", commit)
        self.assertIn("'import_type'        => 'PRODUCT_MASTER'", self.imports)
        self.assertIn("stage_import_rows( $job_id, $staged, 'PRODUCT_MASTER' )", self.imports)
        self.assertIn("Product Master import cannot contain physical stock field", self.imports)
        self.assertEqual("PREVIEW_ONLY", destination["external_action"])
        self.assertFalse(destination["external_commit_allowed"])
        self.assertEqual("EXISTING_MANAGEMENT_OWNER_AUTHORITY", destination["commit_authority"])
        self.assertFalse(destination["physical_stock_quantities_allowed"])

    def test_receiving_requires_the_approved_po_and_active_warehouse_manager(self):
        destination = self.contract["destinations"]["RECEIVING"]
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
        self.assertIn("owner_approval_required", receive_method)
        self.assertIn("OWNER_APPROVED", receive_method)
        self.assertTrue(destination["requires_approved_purchase_order"])
        self.assertEqual(
            [
                "MANAGEMENT_ENTRY",
                "SEPARATE_OWNER_APPROVAL",
                "ACTIVE_WAREHOUSE_MANAGER_ACCEPTS_ACTUAL_QUANTITIES",
            ],
            destination["approval_sequence"],
        )
        self.assertFalse(destination["external_receive_allowed"])
        self.assertEqual("NO_RECEIVE_ACTION", destination["external_action"])

        self.assertIn("purchase_order_required", self.receipts)
        self.assertIn("'status' => 409", self.receipts)
        self.assertEqual("purchase_order_required_HTTP_409", destination["legacy_free_form_receipt_response"])

    def test_worker_intake_operation_is_rejected_at_ingress_and_payload_is_opaque(self):
        dispatch = self.contract["worker_dispatch"]
        self.assertEqual(["erp_job_id", "operation"], dispatch["payload_fields"])
        self.assertEqual("INTAKE_VALIDATE", dispatch["operation"])
        self.assertEqual("WAITING_FOR_ERP_BRIDGE", dispatch["status"])
        self.assertFalse(dispatch["enabled"])
        self.assertFalse(dispatch["source_metadata_allowed"])
        self.assertFalse(dispatch["file_content_allowed"])
        self.assertFalse(dispatch["may_call_wordpress_import_routes"])
        self.assertFalse(dispatch["may_call_business_posting_routes"])
        self.assertFalse(dispatch["may_access_mysql"])
        self.assertFalse(dispatch["generic_sql_or_crud_endpoint"])

        # The future intake contract is metadata-only and disabled. Worker ingress
        # currently accepts exactly ERP_REPORT_READ and rejects every other operation.
        self.assertIn('const allowedOperations = new Set(["ERP_REPORT_READ"]);', self.worker_security)
        self.assertIn('keys.join(",") !== "erp_job_id,operation"', self.worker_security)
        for operation in ("INTAKE_VALIDATE", "ERP_INVENTORY_SUMMARY_READ", "RECONCILIATION_SCAN"):
            self.assertNotIn(f'"{operation}"', self.worker_security)

        self.assertIn('if (operation !== "ERP_REPORT_READ")', self.worker_workflow)
        self.assertIn('"WAITING_FOR_ERP_BRIDGE"', self.worker_workflow)
        for marker in (
            "ERP_INVENTORY_SUMMARY_READ",
            "buildInventoryInsightsUrl",
            "isSafeInventoryPayload",
            "inventory-insights",
        ):
            self.assertNotIn(marker, self.worker_workflow)
        for route in (
            "/import/daily-sales",
            "/import/products",
            "/accounting/purchase-orders",
        ):
            self.assertNotIn(route, self.worker_workflow)

    def test_document_bytes_and_sensitive_metadata_are_excluded_from_external_layer(self):
        content = self.contract["content_handling"]
        for key in (
            "download_enabled",
            "attachment_bytes_to_worker",
            "attachment_bytes_to_d1",
            "message_or_document_content_to_model_prompt",
            "content_to_execution_logs",
            "unapproved_storage_allowed",
            "d1_may_store_source_ids_or_content_hashes",
        ):
            self.assertFalse(content[key], key + " must remain false")

        self.assertEqual(
            "BLOCKED_UNTIL_OWNER_APPROVED_ENCRYPTED_PRIVATE_STORAGE_AND_RECOVERY",
            content["storage_status"],
        )
        self.assertEqual(
            "ERP_CONTROLLED_AUDIT_ONLY_AFTER_APPROVED_IMPLEMENTATION",
            content["source_identity_storage"],
        )
        self.assertEqual(
            "ERP_CONTROLLED_AUDIT_ONLY_AFTER_APPROVED_IMPLEMENTATION",
            content["content_sha256_storage"],
        )

    def test_owner_enablement_gates_are_explicit(self):
        gates = set(self.contract["enablement_gates"])
        self.assertIn("OWNER_APPROVED_GMAIL_LABEL_SCOPE_AND_RUNTIME_OAUTH", gates)
        self.assertIn("SUPPORTED_GOOGLE_DRIVE_CONNECTOR_AND_OWNER_APPROVED_FOLDER_SCOPE", gates)
        self.assertIn("OWNER_APPROVED_ENCRYPTED_PRIVATE_FILE_STORAGE", gates)
        self.assertIn("KEY_ROTATION_RECOVERY_AND_ENCRYPTED_BACKUP_PROOF", gates)
        self.assertIn("EXPLICIT_DESTINATION_SELECTION_AND_EXISTING_ERP_AUTHORIZATION", gates)


if __name__ == "__main__":
    unittest.main()
