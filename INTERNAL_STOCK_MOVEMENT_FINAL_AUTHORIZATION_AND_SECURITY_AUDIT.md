# Internal Stock Movement & Department-wise Inventory Management
## Final Authorization & Security Audit Report

**Audit Date:** 2026-12-02  
**Scope:** Route middleware coverage, controller & service RBAC, tenant/branch/department isolation, Separation of Duties (SoD), legacy bypass closure, and multi-company security.

---

## Summary Classifications

| Security Control | Classification | Primary Evidence |
| --- | --- | --- |
| Inventory route `permission:` middleware coverage | **RESOLVED** | [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php#L184-L242), [`test_h_controller_routes_enforce_permissions_location_authority_and_no_legacy_bypass`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L968) |
| Removal of `auth()->id() ?? 1` impersonation fallback | **RESOLVED** | [`InventoryController::requireAuthorizedUser()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) |
| Strict `discrepancies` permission scope (no `inventory.approve` bleed) | **RESOLVED** | [`InventoryService::approveDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1288), [`InventoryService::rejectDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1668) |
| Deterministic SoD across all submitters, reporter, dispatcher & receiver | **RESOLVED** | [`InventoryService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1310-L1325), [`test_e_discrepancy_cancellation_and_approval_authorization_controls`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L632) |
| Separate delivery & additional dispatch authorization & duplicate ref check | **RESOLVED** | [`InventoryService::resolveDiscrepancySeparateDelivery()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1848), [`test_f_separate_delivery_authorization_duplicate_prevention_and_replacement_receipt`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L736) |
| Legacy `mode=completed` transfer bypass & HTTP 403 error handling | **RESOLVED** | [`InventoryController::transferStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) |

---

## 1. Defense-in-Depth Authorization (`authorizeInventoryActor`)

Every service mutation entry point in [`InventoryService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2219-L2270) enforces:
1. Active user account lookup (`User::with(['role', 'staff'])->find($userId)` + `$user->is_active`).
2. Company membership check: either `$user->company_id === $companyId` or a `user_company_branches` mapping exists for `($user->id, $companyId)` (except global platform super admins).
3. Granular configurable screen permissions via `User::hasAnyPermission($primaryScreen, $allowedActions, ...)` (`requests`, `transfers`, `discrepancies`, `branch_stock_config`).
4. Branch location authority via [`User::hasBranchAuthority()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/User.php) (enforcing assigned branch or `user_company_branches` mapping).
5. Department authority via [`User::hasDepartmentAuthority()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/User.php) where applicable.

---

## 2. Route & Controller Protection Hardening

### Route Middleware (`routes/web.php`)
All inventory route groups explicitly bind screen permissions in [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php#L184-L242):
- `overview`, `movements` -> `permission:stock_overview,view`
- `inward.*`, `opening_stock.*` -> `permission:inward,add`
- `outward.*` -> `permission:outward,add`
- `transfers`, `transfers.store`, `transfers.dispatch`, `requests.dispatch.*` -> `permission:transfers,view` / `permission:transfers,add`
- `adjustments.*` -> `permission:adjustments,view` / `permission:adjustments,add`
- `alerts` -> `permission:alerts,view`
- `requests.*` -> `permission:requests,view` / `add` / `approve`
- `discrepancies.index`, `discrepancies.show` -> `permission:discrepancies,view`
- `discrepancies.write_off.approve`, `discrepancies.write_off.reject` -> `permission:discrepancies,approve`
- `configuration`, `branches.stock_config`, `departments.stock_config` -> `permission:branch_stock_config,view` / `edit`
- `reports.*` -> `permission:stock_reports,view`
- Operational receipt/discrepancy mutation endpoints validate active user, company ownership, and multi-action service RBAC inside controller + service layers (`requireAuthorizedUser()` + `authorizeInventoryActor()`).

### Permission Scopes Seeded
[`RoleAndPermissionSeeder.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/seeders/RoleAndPermissionSeeder.php) includes `branch_stock_config` and `discrepancies` in `$modules['inventory']`; all 396 seeded permissions exist in both `common_erp` and `common_erp_testing`.

### Legacy `mode=completed` Transfer Bypass Closure
In [`InventoryController::transferStore`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php), submitting `mode=completed` by a non-super-admin triggers `abort(403, ...)` **outside** the `try/catch` block so Laravel returns HTTP `403` cleanly instead of converting `HttpException` into a `302` redirect.

---

## 3. Separation of Duties (SoD) Matrix

| Action | Allowed Actors | Blocked Actors |
| --- | --- | --- |
| Approve / Reject Stock Request | Users with `requests.approve` + source/branch authority | Request creator (`requested_by`) |
| Approve / Reject Discrepancy Write-Off | Finance/Inventory Managers with `discrepancies.approve` (explicit `discrepancies` module/screen) | Discrepancy reporter (`created_by`), **any** write-off submitter (`StockDiscrepancyApproval` `action='submitted'`), transfer dispatcher (`dispatched_by`), transfer receiver (`received_by`) |
| Confirm Physical Disposal | Warehouse/Inventory staff with `discrepancies` / `transfers` authority + dest branch authority | Cross-company / unauthorized branch users |
| Resolve via Separate Delivery | Source-authorized actor with `discrepancies.approve` / `transfers.add` | Cross-company users, destination-only actors lacking source authority, actors violating SoD, duplicate delivery references |
| Cancel Outstanding Discrepancy | Actor with explicit `physical_disposition` (`receipt_count_corrected` or `returned_damaged_to_source`) & `discrepancies.approve` | Discrepancy creator without independent review |

*Note:* Previously, querying `->latest()->value('approver_id')` on `StockDiscrepancyApproval` could fail to block multiple submitters created within the same 1-second timestamp. Both `approveDiscrepancyWriteOff()` and `rejectDiscrepancyWriteOff()` now collect all `'submitted'` `approver_id` records via `pluck('approver_id')`.
