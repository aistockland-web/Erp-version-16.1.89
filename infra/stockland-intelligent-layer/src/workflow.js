import { WorkflowEntrypoint } from "cloudflare:workers";

/**
 * This first workflow stage records a durable handoff state only.
 * The WordPress REST bridge is deliberately not wired yet; a later reviewed
 * target will add the narrow REST contract and ERP authorization checks.
 */
export class StocklandAgentWorkflow extends WorkflowEntrypoint {
  async run(event, step) {
    const { erp_job_id: erpJobId, operation } = event.payload;

    return step.do("record-waiting-for-erp-bridge", async () => {
      const now = Math.floor(Date.now() / 1000);
      await this.env.DB.prepare(
        "UPDATE workflow_requests SET status = 'WAITING_FOR_ERP_BRIDGE', updated_at = ? WHERE erp_job_id = ? AND operation = ?",
      ).bind(now, erpJobId, operation).run();

      return {
        erp_job_id: erpJobId,
        operation,
        status: "WAITING_FOR_ERP_BRIDGE",
      };
    });
  }
}
