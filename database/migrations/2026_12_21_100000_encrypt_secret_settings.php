<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Encrypts the passwords, API keys and tokens already saved in Settings (see Setting::SECRET_KEYS),
 * which were plain text in the database and in the settings cache file.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('settings')->whereIn('key', Setting::SECRET_KEYS)->get(['id', 'value']) as $row) {
            $sealed = Setting::seal($row->value);
            if ($sealed !== $row->value) {
                DB::table('settings')->where('id', $row->id)->update(['value' => $sealed]);
            }
        }
        Setting::bust();
    }

    public function down(): void
    {
        foreach (DB::table('settings')->whereIn('key', Setting::SECRET_KEYS)->get(['id', 'value']) as $row) {
            if ($row->value !== null && ($plain = Setting::unseal($row->value)) !== null && $plain !== $row->value) {
                DB::table('settings')->where('id', $row->id)->update(['value' => $plain]);
            }
        }
        Setting::bust();
    }
};
