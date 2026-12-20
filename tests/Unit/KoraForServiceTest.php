<?php

namespace Tests\Unit;

use App\Services\KoraForService;
use PHPUnit\Framework\TestCase;

class KoraForServiceTest extends TestCase
{
    public function test_it_extracts_the_korafor_id_from_a_sirtv_hard_player_url(): void
    {
        $service = new KoraForService();

        $this->assertSame(
            4922874,
            $service->gameIdFromSirTvUrl(
                'https://n2.sirtv.info/hard/2908c7d4425d87350.html?match=4922874'
            )
        );
    }

    public function test_it_extracts_the_id_from_the_legacy_player_url_too(): void
    {
        $service = new KoraForService();

        $this->assertSame(
            4922874,
            $service->gameIdFromSirTvUrl(
                'https://n2.sirtv.info/playerv5.php?match=4922874&key=sample'
            )
        );
    }

    public function test_it_rejects_unapproved_hosts_and_invalid_match_ids(): void
    {
        $service = new KoraForService();

        $this->assertNull($service->gameIdFromSirTvUrl(
            'https://example.com/hard/player.html?match=4922874'
        ));
        $this->assertNull($service->gameIdFromSirTvUrl(
            'https://n2.sirtv.info/hard/player.html?match=abc'
        ));
        $this->assertNull($service->gameIdFromSirTvUrl(
            'https://n2.sirtv.info/hard/player.html'
        ));
    }
}
