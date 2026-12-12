<?php

namespace Tests\Unit\Notifications;

use App\Notifications\NewOrderNotification;
use App\Services\Notifications\AdminOrderNotificationService;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AdminOrderNotificationTest extends TestCase
{
    use CreatesOrderAudience;

    private AdminOrderNotificationService $alerts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderAudience();
        DB::statement('CREATE TABLE Orders_Placed_T (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO Orders_Placed_T VALUES (90),(91)');
        DB::statement('CREATE TABLE Conx_Notifications_T (id TEXT PRIMARY KEY, type TEXT, notifiable_type TEXT, notifiable_id INTEGER, data TEXT, read_at TEXT NULL, created_at TEXT, updated_at TEXT)');
        $this->alerts = app(AdminOrderNotificationService::class);
    }

    public function test_only_distinct_order_viewers_receive_their_own_alert_and_retries_preserve_read_state(): void
    {
        Event::fake([NotificationSent::class]);
        $this->alerts->notify(90, 'ORDER-90');
        $rows = DB::table('Conx_Notifications_T')->orderBy('notifiable_id')->get();
        $this->assertSame([2, 3], $rows->pluck('notifiable_id')->all());
        $this->assertSame('/admin/orders/90', json_decode($rows[0]->data)->url);
        $this->assertSame('/admin/orders/completed/90', json_decode($rows[1]->data)->url);
        $this->assertSame('App\Models\Admin', $rows[0]->notifiable_type);
        $this->assertSame('App\Notifications\NewOrder', $rows[1]->type);
        $this->assertSame('Order ORDER-90 has been created.', json_decode($rows[0]->data)->message);
        $this->assertNotSame($rows[0]->id, $rows[1]->id);

        DB::table('Conx_Notifications_T')->where('notifiable_id', 2)->update(['read_at' => '2026-12-10']);
        $this->alerts->notify(90, 'ORDER-90');
        $this->assertSame(['2026-12-10', null], DB::table('Conx_Notifications_T')->orderBy('notifiable_id')->pluck('read_at')->all());
        Event::assertDispatchedTimes(NotificationSent::class, 2);
        Event::assertDispatched(NotificationSent::class, fn (NotificationSent $event) => $event->channel === 'database' && $event->notification instanceof NewOrderNotification);
    }

    public function test_rollback_and_missing_orders_do_not_publish(): void
    {
        DB::beginTransaction();
        $this->alerts->notify(90, 'ORDER-90');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
        DB::rollBack();
        $this->alerts->notify(1000, 'MISSING');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
    }

    public function test_committed_order_notifies_and_permissions_are_read_again(): void
    {
        DB::transaction(fn () => $this->alerts->notify(90, 'ORDER-90'));
        $this->assertSame(2, DB::table('Conx_Notifications_T')->count());
        DB::table('Security_Model_Has_Permissions_T')->where('model_id', 3)->delete();
        $this->alerts->notify(91, 'ORDER-91');
        $this->assertSame(3, DB::table('Conx_Notifications_T')->count());
        $this->assertSame(1, DB::table('Conx_Notifications_T')->where('notifiable_id', 3)->count());
    }

    public function test_no_eligible_admin_or_missing_permission_tables_never_falls_back_to_account_one(): void
    {
        DB::table('Security_Permissions_T')->delete();
        $this->alerts->notify(90, 'ORDER-90');
        DB::statement('DROP TABLE Security_Permissions_T');
        $this->alerts->notify(91, 'ORDER-91');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
    }

    public function test_framework_defaults_cannot_reactivate_the_retired_broadcaster(): void
    {
        $this->assertSame(['driver' => 'null'], config('broadcasting.connections.pusher'));
        $this->assertInstanceOf(NullBroadcaster::class, Broadcast::connection('pusher'));
    }

    public function test_paid_order_uses_only_the_database_channel(): void
    {
        $this->assertSame(['database'], (new NewOrderNotification(2, 90, 'ORDER-90', true))->via(new \stdClass));
        $this->alerts->notify(90, 'ORDER-90', true);
        $row = DB::table('Conx_Notifications_T')->where('notifiable_id', 2)->first();
        $this->assertSame('Payment is confirmed for order ORDER-90.', json_decode($row->data)->message);
    }
}
