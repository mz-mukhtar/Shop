<?php

namespace Tests\Unit;

use App\Services\InstallationDatabase;
use PHPUnit\Framework\TestCase;

class MariaDbVersionTest extends TestCase
{
    public function test_accepts_the_qualified_series_including_provider_and_protocol_prefixes(): void
    {
        foreach (['10.11.19-MariaDB-cll-lve', '10.11.19-MariaDB-ubu2204', '5.5.5-11.4.13-MariaDB-log'] as $version) {
            $this->assertTrue(InstallationDatabase::supportsVersion($version), $version);
        }
    }

    public function test_rejects_other_engines_and_nearby_unqualified_series(): void
    {
        foreach (['8.4.6', '10.11.19-MySQL', '10.10.19-MariaDB', '10.110.1-MariaDB', '11.3.4-MariaDB', '11.40.1-MariaDB'] as $version) {
            $this->assertFalse(InstallationDatabase::supportsVersion($version), $version);
        }
    }
}
