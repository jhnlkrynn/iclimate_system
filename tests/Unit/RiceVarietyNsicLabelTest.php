<?php

namespace Tests\Unit;

use App\Models\RiceVariety;
use Tests\TestCase;

/** SQA 2026-12-04: the pre-NSIC (Philippine Seed Board) varieties show "No NSIC number", not the body's name. */
class RiceVarietyNsicLabelTest extends TestCase
{
    public function test_seed_board_rows_show_no_nsic_number_and_real_numbers_stay(): void
    {
        $this->assertSame('No NSIC number (approved by the Philippine Seed Board)', (new RiceVariety(['nsic_reg_no' => 'Philippine Seed Board']))->nsicLabel());
        $this->assertSame('NSIC 1994 Rc 18', (new RiceVariety(['nsic_reg_no' => 'NSIC 1994 Rc 18']))->nsicLabel());
        $this->assertNull((new RiceVariety(['nsic_reg_no' => null]))->nsicLabel());
        app()->setLocale('fil');
        $this->assertSame('Walang NSIC number (inaprubahan ng Philippine Seed Board)', (new RiceVariety(['nsic_reg_no' => 'Philippine Seed Board']))->nsicLabel());
    }
}
