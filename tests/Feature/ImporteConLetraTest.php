<?php

namespace Tests\Feature;

use App\Support\ImporteConLetra;
use NumberFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImporteConLetraTest extends TestCase
{
    public static function importes(): array
    {
        return [
            [1, 'UN PESO 00/100 M.N.'],
            [21, 'VEINTIÚN PESOS 00/100 M.N.'],
            [121.5, 'CIENTO VEINTIÚN PESOS 50/100 M.N.'],
            [31, 'TREINTA Y UN PESOS 00/100 M.N.'],
            [1250.5, 'MIL DOSCIENTOS CINCUENTA PESOS 50/100 M.N.'],
            [21000, 'VEINTIÚN MIL PESOS 00/100 M.N.'],
            [1000000, 'UN MILLÓN DE PESOS 00/100 M.N.'],
        ];
    }

    #[DataProvider('importes')]
    public function test_importe_con_letra(float $importe, string $esperado): void
    {
        if (! class_exists(NumberFormatter::class)) {
            $this->markTestSkipped('Requiere la extensión intl.');
        }

        $this->assertSame($esperado, ImporteConLetra::convertir($importe));
    }
}
