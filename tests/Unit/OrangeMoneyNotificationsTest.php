<?php

namespace Tests\Unit;

use App\Services\Payments\OrangeMoneyNotifications;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrangeMoneyNotificationsTest extends TestCase
{
    public static function senders(): array
    {
        return [
            'numéro court +454' => ['+454', true],
            'numéro court sans +' => ['454', true],
            'nom OrangeMoney' => ['OrangeMoney', true],
            'nom OMCI' => ['OMCI', true],
            'numéro ordinaire' => ['+2250700000009', false],
            'numéro local' => ['0711662613', false],
            'autre numéro court' => ['+500', false],
            'numéro qui contient 454' => ['+2250745400000', false],
            'vide' => ['', false],
            'absent' => [null, false],
        ];
    }

    #[DataProvider('senders')]
    public function test_only_orange_money_senders_are_accepted(?string $sender, bool $accepted): void
    {
        $this->assertSame($accepted, OrangeMoneyNotifications::fromOrange($sender));
    }
}
