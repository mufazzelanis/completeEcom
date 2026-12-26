<?php

namespace App\Reports\Support;

/** Bangladesh's 64 districts by division, for the area reports (orders store a district name). */
class BdGeo
{
    public const DIVISIONS = [
        'Dhaka' => ['Dhaka', 'Gazipur', 'Narayanganj', 'Narsingdi', 'Manikganj', 'Munshiganj', 'Tangail', 'Kishoreganj', 'Faridpur', 'Gopalganj', 'Madaripur', 'Rajbari', 'Shariatpur'],
        'Chattogram' => ['Chattogram', 'Chittagong', "Cox's Bazar", 'Coxs Bazar', 'Cumilla', 'Comilla', 'Feni', 'Noakhali', 'Lakshmipur', 'Chandpur', 'Brahmanbaria', 'Rangamati', 'Khagrachhari', 'Bandarban'],
        'Rajshahi' => ['Rajshahi', 'Bogura', 'Bogra', 'Pabna', 'Sirajganj', 'Natore', 'Naogaon', 'Chapainawabganj', 'Joypurhat'],
        'Khulna' => ['Khulna', 'Jashore', 'Jessore', 'Satkhira', 'Bagerhat', 'Kushtia', 'Jhenaidah', 'Magura', 'Narail', 'Chuadanga', 'Meherpur'],
        'Barishal' => ['Barishal', 'Barisal', 'Bhola', 'Patuakhali', 'Pirojpur', 'Jhalokati', 'Barguna'],
        'Sylhet' => ['Sylhet', 'Moulvibazar', 'Habiganj', 'Sunamganj'],
        'Rangpur' => ['Rangpur', 'Dinajpur', 'Kurigram', 'Gaibandha', 'Nilphamari', 'Lalmonirhat', 'Thakurgaon', 'Panchagarh'],
        'Mymensingh' => ['Mymensingh', 'Jamalpur', 'Netrokona', 'Sherpur'],
    ];

    /** SQL turning a district expression into its division ("Other" when unknown). Nested IF, not CASE: MariaDB's ONLY_FULL_GROUP_BY cannot match a CASE (or NULLIF) select to its GROUP BY. */
    public static function divisionCase(string $districtExpr): string
    {
        $sql = "'Other'";
        foreach (array_reverse(self::DIVISIONS, true) as $division => $districts) {
            $list = implode(',', array_map(fn ($d) => "'" . str_replace("'", "''", strtolower($d)) . "'", $districts));
            $sql = "IF(LOWER({$districtExpr}) IN ({$list}), '{$division}', {$sql})";
        }

        return $sql;
    }

    public static function districtsOf(string $division): array
    {
        return self::DIVISIONS[$division] ?? [];
    }

    /** Canonical district names (first spelling of each), for the demo seeder and filter lists. */
    public static function districts(): array
    {
        $skip = ['Chittagong', 'Coxs Bazar', 'Comilla', 'Bogra', 'Jessore', 'Barisal'];

        return array_values(array_diff(array_merge(...array_values(self::DIVISIONS)), $skip));
    }
}
