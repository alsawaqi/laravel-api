<?php

namespace App\Services;

use GuzzleHttp\Client;
use Pusher\PushNotifications\PushNotifications;

class BeamsClient
{
    /** @param list<string> $interests */
    public function notifyOrderDevices(array $interests): void
    {
        if (! $interests) {
            return;
        }

        $client = new PushNotifications([
            'instanceId' => config('services.pusher_beams.instance_id'),
            'secretKey' => config('services.pusher_beams.secret_key'),
        ], new Client(['connect_timeout' => 2, 'timeout' => 4]));

        foreach (array_chunk(array_unique($interests), PushNotifications::MAX_INTERESTS) as $batch) {
            // The authenticated inbox supplies the details. Keep lock screens private.
            $client->publishToInterests($batch, [
                'web' => [
                    'notification' => [
                        'title' => 'New order',
                        'body' => 'Open your admin notifications to view the order.',
                        'icon' => 'https://admin.avinaq.com/logo.jpg',
                        'deep_link' => 'https://admin.avinaq.com/admin',
                    ],
                ],
            ]);
        }
    }
}
