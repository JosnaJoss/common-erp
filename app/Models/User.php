<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'avatar',
        'company_id',
        'branch_id',
        'role_id',
        'staff_id',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function companies()
    {
        return $this->belongsToMany(Company::class, 'user_company_branches')->withPivot('branch_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role && $this->role->slug === 'super-admin' && $this->role->is_system && is_null($this->role->company_id);
    }

    public function hasRole(string $slug): bool
    {
        if (!$this->role) {
            return false;
        }

        return $this->role->slug === $slug || str_starts_with($this->role->slug, $slug . '-');
    }

    public function hasPermission(string $module, string $action): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (!$this->role) {
            return false;
        }

        return $this->role->permissions()
            ->where(function ($q) use ($module) {
                $q->where('module', $module)
                  ->orWhere('screen', $module);
            })
            ->where(function ($q) use ($action) {
                $q->where('action', $action)
                  ->orWhere('action', 'all')
                  ->orWhere(function ($sub) use ($action) {
                      if ($action === 'approve_write_off') {
                          $sub->where('action', 'approve');
                      }
                  });
            })
            ->exists();
    }

    public function hasAnyPermission(string $screenOrModule, array $actions): bool
    {
        foreach ($actions as $action) {
            if ($this->hasPermission($screenOrModule, $action)) {
                return true;
            }
        }
        return false;
    }

    public function hasBranchAuthority(int $companyId, ?int $branchId): bool
    {
        if ($this->isSuperAdmin() || $branchId === null) {
            return true;
        }

        $allowedBranches = \Illuminate\Support\Facades\DB::table('user_company_branches')
            ->where('user_id', $this->id)
            ->where('company_id', $companyId)
            ->whereNotNull('branch_id')
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($this->branch_id !== null) {
            $allowedBranches[] = (int) $this->branch_id;
        }

        $allowedBranches = array_values(array_unique($allowedBranches));

        if (empty($allowedBranches)) {
            return true;
        }

        return in_array((int) $branchId, $allowedBranches, true);
    }

    public function hasDepartmentAuthority(?int $departmentId): bool
    {
        if ($this->isSuperAdmin() || $departmentId === null) {
            return true;
        }

        if ($this->hasRole('company-admin') || $this->hasRole('inventory-manager')) {
            return true;
        }

        if ($this->staff && $this->staff->department_id !== null) {
            return (int) $this->staff->department_id === (int) $departmentId;
        }

        return true;
    }

    protected static function booted()
    {
        static::deleting(function ($user) {
            if (\App\Models\StockDiscrepancyApproval::where('approver_id', $user->id)->exists()) {
                throw new \Exception("Cannot delete User #{$user->name} because historical discrepancy approval audit records exist.");
            }
        });
    }
}
