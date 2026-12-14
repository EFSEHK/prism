<?php

namespace Tests\Unit;

use App\Support\CsvFormulaSanitizer;
use PHPUnit\Framework\TestCase;

class ReportCsvSanitizeTest extends TestCase
{
    public function test_prefixes_formula_triggers(): void
    {
        $this->assertSame("'=1+1", CsvFormulaSanitizer::cell('=1+1'));
        $this->assertSame("'+cmd", CsvFormulaSanitizer::cell('+cmd'));
        $this->assertSame("'@sum", CsvFormulaSanitizer::cell('@sum'));
        $this->assertSame("'-10", CsvFormulaSanitizer::cell('-10'));
    }

    public function test_leaves_plain_values_unchanged(): void
    {
        $this->assertSame('Ali', CsvFormulaSanitizer::cell('Ali'));
        $this->assertSame('70.5', CsvFormulaSanitizer::cell(70.5));
        $this->assertSame('', CsvFormulaSanitizer::cell(null));
        $this->assertSame('1', CsvFormulaSanitizer::cell(true));
        $this->assertSame('0', CsvFormulaSanitizer::cell(false));
    }
}
