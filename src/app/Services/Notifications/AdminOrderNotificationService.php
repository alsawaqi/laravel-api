<?php

namespace App\Services\Notifications;

use App\Models\Admin;
use App\Notifications\NewOrderNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminOrderNotificationService
{
    public function notify(int $orderId, string $orderCode, bool $paid = false): void
    {
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->notify($orderId, $orderCode, $paid));

            return;
        }

        try {
            DB::transaction(function () use ($orderId, $orderCode, $paid) {
                // Serialize callbacks for the same order before checking each recipient's inbox.
                if (! DB::table('Orders_Placed_T')->where('id', $orderId)->lockForUpdate()->first(['id'])) {
                    return;
                }

                foreach ($this->audience()->get()->chunk(100) as $admins) {
                    $alerts = [];
                    foreach ($admins as $admin) {
                        $alerts[$admin->id] = new NewOrderNotification((int) $admin->id, $orderId, $orderCode, $paid);
                    }
                    $recorded = DB::table('Conx_Notifications_T')
                        ->whereIn('id', array_map(fn ($alert) => $alert->id, $alerts))
                        ->pluck('notifiable_id')->flip();

                    foreach ($admins as $admin) {
                        if (! $recorded->has($admin->id)) {
                            $admin->notifyNow($alerts[$admin->id]);
                        }
                    }
                }
            }, 3);
        } catch (Throwable $error) {
            Log::error('Could not record admin order alerts.', ['order_id' => $orderId, 'error_type' => $error::class]);
        }
    }

    private function audience(): Builder
    {
        // The admin app uses App\Models\User for Spatie grants and App\Models\Admin for inbox rows.
        $direct = DB::table('Security_Model_Has_Permissions_T')
            ->where('model_type', 'App\Models\User')
            ->select('model_id', 'permission_id');
        $viaRole = DB::table('Security_Model_Has_Roles_T as membership')
            ->join('Security_Roles_T as role', 'role.id', '=', 'membership.role_id')
            ->join('Security_Role_Has_Permissions_T as assignment', 'assignment.role_id', '=', 'role.id')
            ->where('membership.model_type', 'App\Models\User')
            ->select('membership.model_id', 'assignment.permission_id');

        return Admin::query()->from('Secx_Admin_User_Master_T as admin')
            ->joinSub($direct->unionAll($viaRole), 'grants', 'grants.model_id', '=', 'admin.id')
            ->join('Security_Permissions_T as permission', 'permission.id', '=', 'grants.permission_id')
            ->whereIn('permission.name', ['orders placed', 'order delivery'])
            ->where(fn (Builder $query) => $query->whereNull('admin.No_Login')->orWhere('admin.No_Login', '<=', 0))
            ->groupBy('admin.id')
            ->select('admin.id as id')
            ->selectRaw("MAX(CASE WHEN permission.name = 'orders placed' THEN 1 ELSE 0 END) as can_view_placed");
    }
}
