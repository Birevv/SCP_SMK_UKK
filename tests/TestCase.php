<?php

namespace Tests;

use App\Models\AcademicYear;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\PklService;
use App\Support\PermissionHelper;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        SystemConfiguration::clearCache();
        PermissionHelper::clearCache();
        AcademicYear::clearActiveCache();
        User::clearPklMemoCache();
        PklService::clearMemoCache();

        parent::tearDown();
    }
}
