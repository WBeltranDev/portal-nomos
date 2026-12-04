<?php

namespace Tests\Unit;

use Tests\TestCase;

class InicialesNombreTest extends TestCase
{
    public function test_las_iniciales_quitan_la_tilde(): void
    {
        $this->assertSame('AA', inicialesNombre('ÁNGELA DANIELA', 'ACOSTA RÍOS'));
        $this->assertSame('IR', inicialesNombre('IVÁN DANIEL', 'ROJAS GALINDO'));
        $this->assertSame('NO', inicialesNombre('ñustes', 'Ospina'));
        $this->assertSame('', inicialesNombre(null, null));
    }
}
