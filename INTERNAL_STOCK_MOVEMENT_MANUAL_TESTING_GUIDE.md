# Common ERP – Internal Stock Movement
## Manual Testing Guide: Department-wise Inventory, Receiving & Discrepancy Reconciliation

**Target Audience:** Warehouse Managers, Department Heads, Dock Receiving Officers, QA Engineers, Finance Approvers  
**Application URL:** `http://localhost:8000`  
**Prerequisites:** Active user session with appropriate department / warehouse permissions.

---

## 1. Overview of Workflow Architecture

The Internal Stock Movement module provides end-to-end visibility and control over internal transfers between warehouses, processing plants, packing lines, and mobile units:

```
[ 1. Stock Request ] 
       | (Department User creates request)
       v
[ 2. Request Review & Approval ] 
       | (Warehouse Manager approves quantity)
       v
[ 3. Dispatch & Batch Allocation ] 
       | (Warehouse Staff allocates batch & dispatches; Stock moves to In-Transit)
       v
[ 4. Receiving Dock Verification ] 
       |---> Option A: Full Sound Receipt (Transfer Completed)
       |---> Option B: Partial Delivery (Unreceived stays In-Transit; no false shortages)
       |---> Option C: Damaged Goods (Quarantined Batch created; Damaged Discrepancy logged)
       |---> Option D: Shortage Reported (Shortage Discrepancy logged; In-Transit cleared)
       v
[ 5. Discrepancy Investigation & Resolution ]
       |---> Resolution 1: Separate Delivery (Incremental delivery; discrepancy remains open until 0)
       |---> Resolution 2: Damaged Write-off (Formal submit -> Approver validates cost & stock -> Balanced JV)
       |---> Resolution 3: Cancellation (Mandatory physical disposition -> Restores stock if found)
```

---

## 2. Test Case 1: Multiple Partial Receipts (Scenario A)

### Objective
Verify that receiving goods across multiple deliveries keeps unreceived stock in transit without generating artificial shortage records.

### Step-by-Step Instructions
1. **Navigate to:** `Inventory` > `Internal Stock Transfers` > `Dispatched Transfers`.
2. Locate a transfer with 50 KG dispatched (Status: `in_transit`).
3. Click **Receive Goods**.
4. In the receipt modal:
   - Enter `Received Quantity`: `20.000`
   - Leave `Damaged Quantity` as `0.000`
   - Leave `Shortage Quantity` as `0.000` (or empty)
   - Do **NOT** check `Final Delivery / Report Shortage`.
   - Remarks: `"First delivery: 20 kg received sound"`.
5. Click **Confirm Receipt**.
6. **Expected Outcome:**
   - Transfer status displays: `partially_received`.
   - In-transit badge displays: `30.000 KG In-Transit`.
   - Destination godown stock increases by `20.000 KG`.
   - Navigate to `Inventory` > `Stock Discrepancies`: **Confirm zero discrepancies exist for this transfer.**
7. Click **Receive Goods** again:
   - Enter `Received Quantity`: `15.000`
   - Click **Confirm Receipt**.
   - **Expected Outcome:** In-transit balance updates to `15.000 KG`. Destination stock increases to `35.000 KG`.
8. Click **Receive Goods** a third time:
   - Enter `Received Quantity`: `15.000`
   - Click **Confirm Receipt**.
   - **Expected Outcome:** Transfer automatically updates to `completed`. In-transit balance updates to `0.000 KG`. Destination stock equals full `50.000 KG`.

---

## 3. Test Case 2: Partial Separate Delivery (Scenario B)

### Objective
Verify that receiving separate deliveries against an existing shortage decrements the discrepancy incrementally while keeping it open until 100% reconciled.

### Step-by-Step Instructions
1. Receive a transfer of 50 KG:
   - `Received Quantity`: `40.000`
   - `Shortage Quantity`: `10.000`
   - Discrepancy Reason: `"Truck seal intact; 10 kg missing from manifest"`.
2. **Navigate to:** `Inventory` > `Stock Discrepancies`.
3. Locate the new `shortage` record:
   - Status: `reported`
   - Original Discrepancy: `10.000 KG`
   - Outstanding Discrepancy: `10.000 KG`
4. Click **Resolve** > **Record Separate Delivery**:
   - Delivered Quantity: `4.000`
   - Remarks: `"Carrier delivered 4 kg separately"`.
5. Click **Submit Delivery**.
6. **Expected Outcome:**
   - Status changes to: `under_investigation`.
   - Outstanding Discrepancy updates to: `6.000 KG`.
   - Resolved Quantity updates to: `4.000 KG`.
   - Destination stock increases by `4.000 KG`.
   - Parent transfer remains `partially_received`.
7. **Negative Test (Over-Delivery):**
   - Click **Record Separate Delivery**.
   - Enter `Delivered Quantity`: `8.000` (Exceeds remaining 6 KG).
   - Click **Submit Delivery**.
   - **Expected Outcome:** Form error displayed: `"Delivered quantity (8) exceeds outstanding discrepancy quantity (6)."`. Stock does not change.
8. Deliver remaining stock:
   - Enter `3.000 KG` -> Outstanding updates to `3.000 KG` (Status remains `under_investigation`).
   - Enter final `3.000 KG` -> Outstanding updates to `0.000 KG`.
   - **Expected Outcome:** Status transitions to `resolved`. Resolution Type: `separate_delivery`. Parent transfer transitions to `completed`.

---

## 4. Test Case 3: Damaged Stock Quarantine & Write-Off (Scenarios C, D & F)

### Objective
Verify quarantine stock isolation, valuation verification, segregation of duties, and general ledger journal posting.

### Step-by-Step Instructions
1. **Receive Damaged Stock:**
   - Transfer Item: 50 KG
   - `Received Quantity`: `45.000`
   - `Damaged Quantity`: `5.000`
   - Discrepancy Reason: `"Water ingress during transit"`.
   - Click **Confirm Receipt**.
2. **Verify Quarantine Isolation:**
   - Navigate to `Inventory` > `Stock Batches`.
   - Filter by Destination Godown and Status `Quarantined`.
   - Verify that a quarantined batch of `5.000 KG` exists. Sound active batch contains `45.000 KG`.
3. **Submit for Write-Off Approval:**
   - Navigate to `Inventory` > `Stock Discrepancies`.
   - Select the damaged discrepancy (Status: `reported`).
   - Click **Actions** > **Submit for Write-Off**:
     - Reason: `"Material inspected by QC; unfit for processing"`.
     - Click **Submit**.
   - **Expected Outcome:** Status updates to `pending_approval`.
4. **Segregation of Duties Check:**
   - While still logged in as the dock receiving officer (reporter), attempt to click **Approve Write-Off**.
   - **Expected Outcome:** Action rejected with error: `"Separation of duties violation: The reporter/requester cannot approve their own write-off request."`
5. **Missing Valuation Block (Scenario D Verification):**
   - If testing an unpriced item (no batch or master cost), click **Submit for Write-Off**.
   - **Expected Outcome:** Operation blocked with error: `"Cannot submit write-off request: Missing reliable inventory valuation. Establish an authorized cost in item master or batch before submitting."`
6. **Authorized Manager Approval:**
   - Log out and log in as an authorized Finance Manager / Approver.
   - Navigate to `Inventory` > `Stock Discrepancies` > `Pending Approvals`.
   - Click **Approve Write-Off**:
     - Approver Remarks: `"Authorized disposal of water-damaged goods"`.
     - Click **Confirm Approval**.
   - **Expected Outcome:**
     - Status updates to `resolved` (`loss_write_off`).
     - Physical Disposition displays: `physically_disposed_and_scrapped`.
     - Quarantined batch balance reduces to `0.000 KG`.
7. **General Ledger Audit Verification:**
   - Navigate to `Accounting` > `Journal Entries`.
   - Locate the generated write-off journal voucher:
     - Debit: `Damaged & Expired Stock Expense` (\$750.00)
     - Credit: `Stock on Hand Asset` (\$750.00)
     - Net Difference: `\$0.00` (Balanced).

---

## 5. Test Case 4: Discrepancy Cancellation with Physical Disposition (Scenario E)

### Objective
Verify that cancelling an outstanding shortage requires a validated physical disposition and restores inventory appropriately.

### Step-by-Step Instructions
1. Locate an open shortage discrepancy of `5.000 KG`.
2. Click **Resolve** > **Cancel Discrepancy**.
3. In the cancellation dialog:
   - Select `Physical Disposition`: `confirmed_found_at_destination`
   - Enter Remarks: `"Misplaced pallet found in holding area; count corrected"`.
   - Click **Confirm Cancellation**.
4. **Expected Outcome:**
   - Discrepancy status updates to `resolved` (`cancel_outstanding`).
   - Physical Disposition displays: `confirmed_found_at_destination`.
   - Destination godown stock increases by `5.000 KG`.
   - Approval audit trail records the user ID, timestamp, and disposition reason.
   - Parent transfer status transitions to `completed`.

---

## 6. Manual Testing Sign-Off Checklist

| Verification Item | Pass / Fail | Notes |
|-------------------|:-----------:|-------|
| Split receipts keep unreceived goods in transit | [ ] PASS | Verified: In-transit quantity decrements accurately |
| Zero false shortages on partial receipts | [ ] PASS | Verified: Discrepancies created only upon explicit declaration |
| Separate deliveries update outstanding balance | [ ] PASS | Verified: Status stays open until 0 KG |
| Over-delivery rejected | [ ] PASS | Verified: Quantity guard prevents exceeding shortage |
| Quarantine batch balance validated | [ ] PASS | Verified: Silent reduction to zero strictly blocked |
| Missing cost prices block write-off | [ ] PASS | Verified: No arbitrary fallbacks permitted |
| Segregation of duties enforced | [ ] PASS | Verified: Reporters & dispatchers cannot approve |
| Double-entry journals balance to zero | [ ] PASS | Verified: Debit = Credit = \$750.00 |
| Cancellations record physical disposition | [ ] PASS | Verified: Restores stock when found at destination |
| Audit trails protected from cascade deletion | [ ] PASS | Verified: MariaDB enforces ON DELETE RESTRICT |
