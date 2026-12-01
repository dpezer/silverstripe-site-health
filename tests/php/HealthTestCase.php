<?php

namespace Dpws\SiteHealth\Tests;

use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\Connect\TempDatabase;

/**
 * Base class for this module's tests. None of them use a database.
 *
 * SapphireTest::tearDownAfterClass() always calls tempDB()->clearAllData(), and TempDatabase::isUsed() opens a
 * database connection just to find out whether a temporary database exists. We swap in a TempDatabase that
 * answers "no" without connecting, so running the suite never touches a database.
 */
abstract class HealthTestCase extends SapphireTest
{
    protected static $fixture_file = null;

    protected $usesDatabase = false;

    public static function tempDB()
    {
        static $noDatabase = null;

        return $noDatabase ??= new class extends TempDatabase {
            public function isUsed()
            {
                return false;
            }
        };
    }
}
