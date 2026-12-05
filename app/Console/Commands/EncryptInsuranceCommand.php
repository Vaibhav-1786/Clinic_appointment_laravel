<?php

namespace App\Console\Commands;

use App\Models\InsuranceProfile;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Encrypts legacy plaintext policy numbers / member ids in place. Safe to re-run (already-encrypted values are skipped). Take a backup first. */
class EncryptInsuranceCommand extends Command
{
    protected $signature = 'billing:encrypt-insurance {--dry-run : Only count the rows that would change}';
    protected $description = 'Encrypt legacy plaintext insurance policy numbers and member ids';

    public function handle(): int
    {
        $n = 0;
        foreach (DB::table('insurance_profiles')->select('id', 'policy_number', 'member_id')->get() as $r) {
            $upd = [];
            foreach (['policy_number', 'member_id'] as $col) {
                $v = $r->{$col};
                if ($v === null || $v === '') {
                    continue;
                }
                try {
                    Crypt::decryptString($v);
                } catch (DecryptException) {
                    $upd[$col] = Crypt::encryptString($v);
                }
            }
            if ($upd) {
                $n++;
                if (! $this->option('dry-run')) {
                    DB::table('insurance_profiles')->where('id', $r->id)->update($upd);
                }
            }
        }
        $this->info(($this->option('dry-run') ? 'Would encrypt ' : 'Encrypted ').$n.' row(s).');

        return self::SUCCESS;
    }
}
