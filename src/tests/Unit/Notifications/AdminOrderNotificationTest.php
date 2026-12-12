<?php

namespace Tests\Unit\Notifications;

use App\Events\OrderCreated;
use App\Events\OrderPlaced;
use App\Models\ConxDatabaseNotification;
use App\Services\BeamsClient;
use App\Services\Notifications\AdminOrderNotificationService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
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
        DB::statement("INSERT INTO Conx_Notification_Devices_T VALUES (1,'ungranted',1),(2,'first',1),(2,'off',0),(2,'second',1),(3,'third',1),(4,'blocked',1)");
        $this->alerts = app(AdminOrderNotificationService::class);
    }

    public function test_only_distinct_order_viewers_receive_their_own_alert_and_retries_preserve_read_state(): void
    {
        $push = $this->spy(BeamsClient::class);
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
        $push->shouldHaveReceived('notifyOrderDevices')->once()->with([
            'admin-orders-'.hash('sha256', '2:first'),
            'admin-orders-'.hash('sha256', '2:second'),
            'admin-orders-'.hash('sha256', '3:third'),
        ]);
    }

    public function test_rollback_and_missing_orders_do_not_publish(): void
    {
        $push = $this->spy(BeamsClient::class);
        DB::beginTransaction();
        $this->alerts->notify(90, 'ORDER-90');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
        DB::rollBack();
        $this->alerts->notify(1000, 'MISSING');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
        $push->shouldNotHaveReceived('notifyOrderDevices');
    }

    public function test_committed_order_survives_browser_delivery_error_and_permissions_are_read_again(): void
    {
        $this->mock(BeamsClient::class)->shouldReceive('notifyOrderDevices')->andThrow(new RuntimeException('push unavailable'));
        DB::transaction(fn () => $this->alerts->notify(90, 'ORDER-90'));
        $this->assertSame(2, DB::table('Conx_Notifications_T')->count());
        DB::table('Security_Model_Has_Permissions_T')->where('model_id', 3)->delete();
        $this->alerts->notify(91, 'ORDER-91');
        $this->assertSame(3, DB::table('Conx_Notifications_T')->count());
        $this->assertSame(1, DB::table('Conx_Notifications_T')->where('notifiable_id', 3)->count());
    }

    public function test_no_eligible_admin_or_missing_permission_tables_never_falls_back_to_account_one(): void
    {
        $push = $this->spy(BeamsClient::class);
        DB::table('Security_Permissions_T')->delete();
        $this->alerts->notify(90, 'ORDER-90');
        DB::statement('DROP TABLE Security_Permissions_T');
        $this->alerts->notify(91, 'ORDER-91');
        $this->assertSame(0, DB::table('Conx_Notifications_T')->count());
        $push->shouldNotHaveReceived('notifyOrderDevices');
    }

    public function test_customer_notices_do_not_push_to_admin_browsers_and_public_events_have_no_details(): void
    {
        $push = $this->spy(BeamsClient::class);
        ConxDatabaseNotification::create([
            'type' => 'customer.order_update',
            'notifiable_type' => 'App\Models\User',
            'notifiable_id' => 5,
            'data' => ['order_id' => 90],
        ]);
        $push->shouldNotHaveReceived('notifyOrderDevices');
        $this->assertSame(['refresh' => true], (new OrderPlaced(90, 'ORDER-90', 10.6))->broadcastWith());
        $this->assertSame(['refresh' => true], (new OrderCreated(90, ['order_id' => 90]))->broadcastWith());
    }
}
