<?php

namespace App\Console\Commands;

use App\Models\StudentHeadAssignment;
use Illuminate\Console\Command;

class ExpireTemporaryHeads extends Command
{
    protected $signature = 'heads:expire-temporary';

    protected $description = 'End temporary Student Heads whose end date has passed.';

    public function handle(): int
    {
        $this->info('Ended ' . StudentHeadAssignment::expireTemporary() . ' temporary head(s).');

        return self::SUCCESS;
    }
}