<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            ProvinceSeeder::class,
            RegencySeeder::class,
            DistrictSeeder::class,
            VillageSeeder::class,
            CooperativeSeeder::class,
            ProgramTypeSeeder::class,
            PimpinanRoleSeeder::class,
            PembinaRoleSeeder::class,
            RoleAudienceSeeder::class,
            ReportingPeriodPermissionSeeder::class,
            CooperativeDocumentPermissionSeeder::class,
            RatMeetingPermissionSeeder::class,
            CooperativeDocumentTypeSeeder::class,
            CooperativeMonitoringPermissionSeeder::class,
            CooperativePerformanceAssessmentPermissionSeeder::class,
            PosPagePermissionSeeder::class,
            PosShiftPermissionSeeder::class,
            StockCardPermissionSeeder::class,
            PosTransactionPermissionSeeder::class,
            MemberCreditPermissionSeeder::class,
            ConsignmentPermissionSeeder::class,
            AgencyPermissionSeeder::class,
            PaymentReviewPermissionSeeder::class,
            UserStatusPermissionSeeder::class,
            UserSeeder::class,
            SavingTypeSeeder::class,
            PaymentMethodSeeder::class,
            ChartOfAccountSeeder::class,
            ShuAllocationTypeSeeder::class,
            SimkopdesFinancialAccountSeeder::class,
        ]);
    }
}
