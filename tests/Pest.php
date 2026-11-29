<?php

use Tests\TestCase;

// Semua tes di tests/Feature memakai TestCase Laravel (getJson(), get(), dst.).
pest()->extend(TestCase::class)->in('Feature');
