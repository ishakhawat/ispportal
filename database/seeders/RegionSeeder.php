<?php

namespace Database\Seeders;

use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Bangladesh's eight divisions. Safe to run again: existing rows are left alone.
 */
class RegionSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = [
            'DHA' => 'Dhaka',
            'CTG' => 'Chattogram',
            'RAJ' => 'Rajshahi',
            'KHU' => 'Khulna',
            'BAR' => 'Barishal',
            'SYL' => 'Sylhet',
            'RAN' => 'Rangpur',
            'MYM' => 'Mymensingh',
        ];

        foreach ($divisions as $code => $name) {
            Region::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
