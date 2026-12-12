<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

class NewOrderNotification extends Notification
{
    public function __construct(
        int $adminId,
        private readonly int $orderId,
        private readonly string $orderCode,
        private readonly bool $paid,
    ) {
        // Keep IDs compatible with previous alerts so replay never resets a read inbox.
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "avinaq:new-order:$orderId:admin:$adminId")->toString();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'App\Notifications\NewOrder';
    }

    public function toDatabase(object $notifiable): array
    {
        $url = $notifiable->can_view_placed ? '/admin/orders/' : '/admin/orders/completed/';

        return [
            'title' => $this->paid ? 'New Paid Order Has Been Created' : 'New Order Has Been Created',
            'message' => $this->paid ? "Payment is confirmed for order $this->orderCode." : "Order $this->orderCode has been created.",
            'order_id' => $this->orderId,
            'url' => $url.$this->orderId,
        ];
    }
}
