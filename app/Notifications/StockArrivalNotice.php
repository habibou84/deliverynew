<?php

namespace App\Notifications;

use App\Models\StockArrival;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Arrivage annoncé par un marchand, ou en retard : aux agents de dépôt (onglet Stock › Arrivages).
 */
class StockArrivalNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public StockArrival $arrival, public string $title, public string $body) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'stock_arrival',
            'title' => $this->title,
            'body' => $this->body,
            'stock_arrival_id' => $this->arrival->id,
            'href' => '/admin/stock?tab=arrivals',
        ];
    }
}
