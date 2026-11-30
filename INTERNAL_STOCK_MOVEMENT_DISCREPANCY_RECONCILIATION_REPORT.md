# INTERNAL STOCK MOVEMENT & DEPARTMENT-WISE INVENTORY MANAGEMENT
## Physical Stock & Financial Discrepancy Reconciliation Report

### 1. The 100 kg Benchmark Scenario

To verify that the Common ERP internal stock movement engine satisfies real-world inventory controls, the complete physical, logistical, and accounting treatment of the benchmark delivery variance scenario was audited and verified:

- **Dispatched from Source Warehouse**: `100.000 kg` (Batch `BAT-CHILLI-001`, unit cost: $150.00)
- **Physically Counted & Accepted by Destination**: `92.000 kg`
- **Physically Received but Damaged**: `5.000 kg`
- **Missing / Short-Shipped in Transit**: `3.000 kg`

---

### 2. Precise Physical and Accounting Treatment

```mermaid
flowchart TD
    subgraph Dispatch["1. Warehouse Dispatch (100 kg)"]
        SrcBatch["Source Godown Batch BAT-CHILLI-001<br/>Deducted: -100 kg"]
        InTransit["In-Transit Tracking<br/>in_transit_qty = 100 kg<br/>(Transfer status: in_transit)"]
        SrcBatch --> InTransit
    end

    subgraph Receipt["2. Destination Physical Receipt Count"]
        InTransit --> Acc["Accepted Goods: 92 kg<br/>(Sound condition)"]
        InTransit --> Dmg["Damaged Goods: 5 kg<br/>(Physical custody at site)"]
        InTransit --> Mis["Missing Goods: 3 kg<br/>(Never arrived)"]
    end

    subgraph Custody["3. Immediate Storage & Discrepancy Logging"]
        Acc --> DestActive["Destination Godown Active Batch<br/>Inward: +92 kg (Available for Prod/Sale)"]
        Dmg --> DestQuarantine["Destination Godown Quarantined Batch<br/>Inward: +5 kg (status = 'quarantined')<br/>Quarantined from consumption"]
        Dmg --> DiscDmg["StockDiscrepancy #1<br/>type: damaged_goods, qty: 5 kg<br/>dest_godown_id, status: reported"]
        Mis --> DiscMis["StockDiscrepancy #2<br/>type: shortage, qty: 3 kg<br/>source_godown_id, status: reported"]
    end

    subgraph WriteOff["4. Authorized Loss Write-Off & Financial GL"]
        DiscDmg --> WODmg["Write-Off Approval (Damaged)"]
        WODmg --> ClearQuarantine["Deduct 5 kg from Quarantined Batch (Balance: 0 kg)"]
        WODmg --> GLDmg["Journal Entry #1<br/>Dr. Damaged Stock Expense $750<br/>Cr. Stock on Hand Asset $750"]

        DiscMis --> WOMis["Write-Off Approval (Shortage)"]
        WOMis --> ClearShortage["Transit Loss Adjustment #2"]
        WOMis --> GLMis["Journal Entry #2<br/>Dr. Inventory Shortage Expense $450<br/>Cr. Stock on Hand Asset $450"]
    end

    subgraph Reconciled["5. Final Reconciliation & Closure"]
        ClearQuarantine --> Complete["Transfer Status: completed<br/>100 kg Fully Accounted (92 + 5 + 3 = 100)"]
        ClearShortage --> Complete
    end
```

#### 2.1 Where the 92 kg Accepted Goods Are Recorded
- **Physical Custody**: Destination Godown (e.g., *Production Store*).
- **Batch Record**: In-warded into `StockBatch` under `batch_no = 'BAT-CHILLI-001'` with `status = 'active'`.
- **Stock Movement**: `StockMovement` of type `transfer_in` / `inward` for `+92.000 kg`.
- **Operational Availability**: Fully available for shop-floor manufacturing consumption or sales issues.

#### 2.2 Where the 5 kg Damaged Goods Are Recorded and Controlled
- **Physical Custody**: Destination Godown gate / quarantine bay. The goods physically arrived, but cannot be consumed or sold.
- **Quarantine Control**: In-warded into Destination Godown under a designated quarantine batch `BAT-CHILLI-001-QUARANTINE` with `status = 'quarantined'`.
- **Non-Inflation Invariant**: The warehouse valuation reflects that 5 kg physical material is on site awaiting investigation, but **shop-floor operators cannot consume it** because manufacturing engines only draw active batches.
- **Audit Tracking**: A distinct `StockDiscrepancy` record is generated:
  - `discrepancy_type`: `'damaged_goods'`
  - `discrepancy_qty`: `5.000 kg`
  - `dest_godown_id`: Destination Godown
  - `quarantine_batch_id`: Foreign key pointing to the quarantine batch
  - `status`: `'reported'`

#### 2.3 How the 3 kg Missing Goods Remain Traceable Under Investigation
- **Logistical Status**: Missing from package/seal. The goods were dispatched out of Source Godown, but never arrived physically at Destination.
- **Traceability**: Tracked via an independent `StockDiscrepancy` record:
  - `discrepancy_type`: `'shortage'`
  - `discrepancy_qty`: `3.000 kg`
  - `source_godown_id`: Source Warehouse
  - `status`: `'reported'`
- **Carrier Liability**: Sits as an open transit claim against the carrier or dispatcher pending investigation.

---

### 3. Discrepancy Resolution Pathways & Financial Impacts

The Common ERP system provides four distinct resolution pathways for delivery discrepancies:

| Resolution Pathway | Operational Mechanism | Inventory Impact | Accounting Impact | Transfer Status Effect |
|---|---|---|---|---|
| **Option A: Replacement Dispatch** | Warehouse dispatches replacement stock against remaining requisition quota. | Deducts new batch from source warehouse; creates new transfer in transit. | None (internal transfer). | Original discrepancy set to `pending_additional_dispatch`. |
| **Option B: Separate Delivery** | Missing goods arrive on a subsequent delayed delivery vehicle. | Inwards delivered quantity into destination active batch; reduces shortage qty. | None (inward asset recognition). | Discrepancy marked `resolved` (`separate_delivery`). |
| **Option C: Loss Write-Off** | Authorized manager approves formal loss write-off following inspection. | Damaged: Decreases destination quarantine batch to 0.<br/>Shortage: Confirms transit loss adjustment. | **Damaged**: Dr. Damaged Stock Expense / Cr. Stock on Hand.<br/>**Shortage**: Dr. Inventory Shortage Expense / Cr. Stock on Hand. | Discrepancy marked `resolved` (`loss_write_off`). |
| **Option D: Cancel Outstanding** | Supplier or warehouse cannot fulfill variance; unfulfilled portion cancelled. | Quota cancelled on requisition; no physical stock moved. | None. | Discrepancy marked `resolved` (`cancel_outstanding`). |

---

### 4. Mathematical Reconciliation & Transfer Completion Invariant

#### 4.1 Master Reconciliation Equation
At any second during the lifecycle, the 100.000 kg is accounted for by the exact formula:

$$\text{Dispatched Qty (100)} = \text{Accepted Qty (92)} + \text{Quarantined Damaged Qty (5)} + \text{Shortage Variance (3)} + \text{Remaining In-Transit (0)}$$

Upon resolution:

$$\text{Total Dispatched (100)} = \text{Accepted (92)} + \text{Resolved Damaged (5)} + \text{Resolved Shortage (3)}$$

#### 4.2 Strict Transfer Completion Rule
A `StockTransfer` **CANNOT** transition to status `'completed'` if:
1. ANY line item has `in_transit_qty > 0`.
2. ANY `StockDiscrepancy` linked to the transfer has `status` other than `'resolved'` or `'cancelled'`.

Even if `in_transit_qty` reaches 0 upon delivery verification, if variances exist (5 kg damaged and 3 kg shortage), the transfer is held in status `'partially_received'`. It automatically transitions to `'completed'` **only when all variances are resolved**.

---

### 5. Quantity Invariants & Over-Receipt Prevention

The implementation enforces the following mathematical invariants:

1. **Over-Dispatch Prevention**: `dispatchStockRequest` validates that `cumulative_dispatched + new_dispatch <= approved_qty` and that `dispatch_qty <= batch.quantity`. Over-dispatch throws an immediate exception.
2. **Over-Receipt Prevention**: `receiveTransferWithDiscrepancies` validates that `received_qty + damaged_qty <= in_transit_qty`.
3. **Negative Quantity Prevention**: Quantities less than 0 throw validation exceptions.
4. **Duplicate Receipt Prevention**: `StockTransfer` and `StockTransferItem` rows are locked with `lockForUpdate()`. Fully accounted items (`in_transit_qty == 0`) are ignored or rejected.
5. **Duplicate Discrepancy Prevention**: Re-submitting receipts updates existing open discrepancies instead of creating redundant rows.
6. **Duplicate Write-Off & Double Journal Posting Prevention**: `approveDiscrepancyWriteOff` uses pessimistic locking (`lockForUpdate()`). If the discrepancy is already `resolved` or has `stock_adjustment_id`, execution halts immediately.
