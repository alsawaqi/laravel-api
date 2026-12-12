<?php

namespace App\Services\Notifications;

use App\Services\BeamsClient;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Throwable;

class AdminOrderNotificationService
{
    public function notify(int $orderId, string $orderCode, bool $paid = false): void
    {
        // No alert for a rolled-back checkout, even if invoked inside an outer transaction.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->notify($orderId, $orderCode, $paid));

            return;
        }

        try {
            $recipients = DB::transaction(function () use ($orderId, $orderCode, $paid) {
                // Serialize replays for one order. Never overwrite a recipient's read timestamp.
                $order = DB::table('Orders_Placed_T')->where('id', $orderId)->lockForUpdate()->first(['id']);
                if (! $order) {
                    return [];
                }

                $rows = [];
                $now = now();
                foreach ($this->audience()->get() as $account) {
                    $adminId = (int) $account->admin_id;
                    $url = (int) $account->can_view_placed ? '/admin/orders/' : '/admin/orders/completed/';
                    $rows[$adminId] = [
                        'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "avinaq:new-order:$orderId:admin:$adminId")->toString(),
                        'type' => 'App\Notifications\NewOrder',
                        'notifiable_type' => 'App\Models\Admin',
                        'notifiable_id' => $adminId,
                        'data' => json_encode([
                            'title' => $paid ? 'New Paid Order Has Been Created' : 'New Order Has Been Created',
                            'message' => $paid ? "Payment is confirmed for order $orderCode." : "Order $orderCode has been created.",
                            'order_id' => $orderId,
                            'url' => $url.$orderId,
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Bound parameter counts for SQL Server and insert a whole audience atomically.
                foreach (array_chunk($rows, 100, true) as $batch) {
                    $recorded = DB::table('Conx_Notifications_T')
                        ->whereIn('id', array_column($batch, 'id'))->pluck('notifiable_id');
                    foreach ($recorded as $id) {
                        unset($batch[$id], $rows[$id]);
                    }
                    if ($batch) {
                        DB::table('Conx_Notifications_T')->insert(array_values($batch));
                    }
                }

                return array_keys($rows);
            }, 3);
        } catch (Throwable $error) {
            Log::error('Could not record admin order alerts.', ['order_id' => $orderId, 'error_type' => $error::class]);

            return;
        }

        if (! $recipients) {
            return;
        }

        try {
            $interests = [];
            foreach (array_chunk($recipients, 500) as $ids) {
                $devices = DB::table('Conx_Notification_Devices_T')
                    ->whereIn('User_Id', $ids)->where('Is_Enabled', true)
                    ->get(['User_Id as admin_id', 'Beams_Device_Id as device_id']);
                foreach ($devices as $device) {
                    // Matches the topic issued by the authenticated admin device registration.
                    $interests[] = 'admin-orders-'.hash('sha256', $device->admin_id.':'.$device->device_id);
                }
            }
            if ($interests) {
                app(BeamsClient::class)->notifyOrderDevices($interests);
            }
        } catch (Throwable $error) {
            Log::warning('Admin inbox updated but browser alerts failed.', ['order_id' => $orderId, 'error_type' => $error::class]);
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

        return DB::table('Secx_Admin_User_Master_T as admin')
            ->joinSub($direct->unionAll($viaRole), 'grants', 'grants.model_id', '=', 'admin.id')
            ->join('Security_Permissions_T as permission', 'permission.id', '=', 'grants.permission_id')
            ->whereIn('permission.name', ['orders placed', 'order delivery'])
            ->where(fn (Builder $query) => $query->whereNull('admin.No_Login')->orWhere('admin.No_Login', '<=', 0))
            ->groupBy('admin.id')
            ->select('admin.id as admin_id')
            ->selectRaw("MAX(CASE WHEN permission.name = 'orders placed' THEN 1 ELSE 0 END) as can_view_placed");
    }
}
