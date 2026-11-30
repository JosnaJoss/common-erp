# INTERNAL STOCK MOVEMENT & DEPARTMENT-WISE INVENTORY MANAGEMENT
## Discrepancy Audit Protection & Configurable Approval Security Report

### 1. Discrepancy Audit-History Protection

#### 1.1 The Foreign Key Cascade Hazard Identified
In the initial schema migration, foreign key relationships in `stock_discrepancies` and `stock_discrepancy_approvals` were configured with `cascadeOnDelete()`:
- `stock_transfers` -> `cascadeOnDelete()`
- `items` -> `cascadeOnDelete()`
- `godowns` -> `cascadeOnDelete()`
- `users` (approvers) -> `cascadeOnDelete()`

**Audit Hazard**: Stock discrepancies and write-off authorizations represent **statutory and financial accounting records of inventory loss, shrinkage, water damage, or transit theft**. If a user deleted a historical stock transfer, master item, warehouse godown, or user profile, the RDBMS cascade engine would have permanently and silently erased the discrepancy and approval audit logs.

#### 1.2 Multi-Layered Protection Strategy Implemented
To permanently safeguard historical discrepancy evidence, a defense-in-depth architecture was implemented:

1. **Database Schema Soft Deletes**:
   Migration `2026_11_30_000001_enhance_discrepancy_audit_protection_and_reconciliation.php` added `deleted_at` (`$table->softDeletes()`) to both `stock_discrepancies` and `stock_discrepancy_approvals`. Even if an explicit deletion call is triggered, the row remains safely stored in the database.
2. **Model-Level Restricted Deletion Guards**:
   Model lifecycle hooks (`booted()`) were implemented across four core entities:
   - **`StockTransfer`**:
     ```php
     static::deleting(function ($transfer) {
         if ($transfer->discrepancies()->exists()) {
             throw new \Exception("Cannot delete Stock Transfer #{$transfer->transfer_no} because historical discrepancy audit records exist.");
         }
     });
     ```
   - **`Item`**:
     ```php
     static::deleting(function ($item) {
         if (\App\Models\StockDiscrepancy::where('item_id', $item->id)->exists()) {
             throw new \Exception("Cannot delete Item #{$item->name} because historical stock discrepancy audit records exist.");
         }
     });
     ```
   - **`Godown`**:
     ```php
     static::deleting(function ($godown) {
         if (\App\Models\StockDiscrepancy::where('source_godown_id', $godown->id)->orWhere('dest_godown_id', $godown->id)->exists()) {
             throw new \Exception("Cannot delete Godown #{$godown->name} because historical stock discrepancy audit records exist.");
         }
     });
     ```
   - **`User`**:
     ```php
     static::deleting(function ($user) {
         if (\App\Models\StockDiscrepancyApproval::where('approver_id', $user->id)->exists()) {
             throw new \Exception("Cannot delete User #{$user->name} because historical discrepancy approval audit records exist.");
         }
     });
     ```

This multi-layer strategy guarantees that neither web requests, artisan commands, nor raw developer scripts can erase discrepancy audit trails.

---

### 2. Configurable Role-Based Approval Architecture

#### 2.1 Dynamic Company-Specific Roles & Permissions
Approval authority does **not** rely on hardcoded job titles or string matching on titles. Instead, it natively utilizes Common ERP's company-specific Role-Based Access Control (RBAC) engine:

- **Permission Slug**: `discrepancies.approve_write_off` (Module: `discrepancies`, Action: `approve_write_off`)
- **Authority Check**:
  ```php
  $user = \App\Models\User::find($userId);
  if (!$user->isSuperAdmin()) {
      if ($user->company_id !== $discrepancy->company_id) {
          throw new Exception("Unauthorized: Approver does not belong to the discrepancy's company.");
      }
      if (!$user->hasPermission('discrepancies', 'approve_write_off') && 
          !$user->hasPermission('discrepancies', 'all') && 
          !$user->hasPermission('inventory', 'all')) {
          throw new Exception("Unauthorized: User does not have permission to approve discrepancy write-offs.");
      }
  }
  ```
- **Custom Company Roles**: Company administrators can create company-specific roles (e.g., *Loss Prevention Lead*, *Finance Controller*, *Plant Auditor*) and grant them the `discrepancies.approve_write_off` permission without touching application code.

#### 2.2 Strict Separation of Duties (Four-Point Segregation)
To prevent internal fraud, self-authorization, or collusion, the system enforces a strict four-point segregation rule:

| Role in Transaction | Eligible to Approve Write-Off? | Violation Message |
|---|:---:|---|
| **Transfer Creator** (`transfer->created_by`) | ❌ **BLOCKED** | *"Separation of duties violation: The user who created the transfer cannot approve its write-off."* |
| **Transfer Dispatcher** (`transfer->dispatched_by`) | ❌ **BLOCKED** | *"Separation of duties violation: The dispatcher cannot approve write-off of goods they dispatched."* |
| **Transfer Receiver** (`transfer->received_by`) | ❌ **BLOCKED** | *"Separation of duties violation: The receiver who accepted goods cannot approve write-offs."* |
| **Discrepancy Reporter** (`discrepancy->created_by`) | ❌ **BLOCKED** | *"Separation of duties violation: The reporter of the discrepancy cannot approve the write-off."* |
| **Write-Off Submitter** (`discrepancy_approvals.approver_id`) | ❌ **BLOCKED** | *"Separation of duties violation: The user who requested the write-off cannot approve it."* |
| **Independent Authorized Manager** |  **AUTHORIZED** | Approval processed with double-entry journal posting. |

#### 2.3 Rejection, Revision, and Resubmission Workflow
Write-off requests are not simple binary toggles; they support a complete review lifecycle:
1. **Submission**: Discrepancy placed in `status = 'pending_approval'`; logged in `stock_discrepancy_approvals` with `action = 'submitted'`.
2. **Rejection**: If the approver determines evidence is lacking, they reject the write-off with a mandatory justification:
   - Discrepancy transitions to `status = 'rejected'`.
   - Logged in `stock_discrepancy_approvals` with `action = 'rejected'`.
3. **Investigation & Revision**: The investigator updates notes or attaches transporter correspondence (`status = 'under_investigation'`).
4. **Resubmission**: The investigator resubmits the write-off for approval. Status transitions back to `'pending_approval'`, maintaining full historical revision logs.
5. **Approval**: Authorized independent manager approves. Status transitions to `'resolved'`, resolution type `'loss_write_off'`, and double-entry general ledger voucher is posted.
