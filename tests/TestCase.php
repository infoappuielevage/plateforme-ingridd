<?php

namespace Tests;

use App\Support\ResourceAccess;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Voir le docblock de App\Support\ResourceAccess::reinitialiserCache() :
     * ce cache mémoire ne pose problème qu'à l'intérieur d'un seul
     * processus PHP partagé entre plusieurs tests (le cas de PHPUnit), donc
     * jamais en production. On le vide avant CHAQUE test pour qu'un rôle
     * recréé avec un slug déjà utilisé par un test précédent (ex. "rh")
     * reparte avec des permissions fraîches.
     */
    protected function setUp(): void
    {
        parent::setUp();

        ResourceAccess::reinitialiserCache();
    }
}
