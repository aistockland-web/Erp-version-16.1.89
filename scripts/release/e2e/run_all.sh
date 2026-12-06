#!/usr/bin/env bash
# Synthetic-data business workflow regression on a DISPOSABLE site already running the master installer.
# Usage: STOCKLAND_DISPOSABLE_SITE=yes run_all.sh <wp-path>
set -euo pipefail
[[ "${STOCKLAND_DISPOSABLE_SITE:-}" == "yes" ]] || { echo "Refusing: disposable site only"; exit 2; }
H="$(cd "$(dirname "$0")" && pwd)"; WP="wp --path=${1:?wp path} --allow-root"
for s in s1_users_product s1b_sync_roles s2_procurement_receipt s3_transfer s4_sales_return_close s5_accounting_ap s6_customer_invoice s7_payroll_calculator_vectors s8_transfer_notifications s9_schema_governance s10_management_intelligence_persistence s11_stock_balance_variant_identity_migration s12_daily_pos_import_contract s13_dashboard_filters s14_reports_explorer_columns s15_hr_payroll_rule_contract s17_company_location_profile s16_payroll_cycle s18_hr_library_edit s27_sop_document_management s19_pos_integration_hub s20_payroll_release_rules s21_requisition_approval_e2e s22_daily_pos_real_import_e2e s23_product_master_import_e2e s24_practical_business_cycle_e2e s25_pos_channels_and_password_e2e s26_capacity_profile_e2e s28_editable_brand s29_stock_lock_across_dates; do
  echo "######## $s"; $WP eval-file "$H/$s.php"
done
