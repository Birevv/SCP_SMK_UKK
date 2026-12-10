<?php

declare(strict_types=1);

namespace App\Support;

class ShieldPermissionCatalog
{
    /**
     * @var list<string>
     */
    public const RESOURCE_METHODS = [
        'ViewAny',
        'View',
        'Create',
        'Update',
        'Delete',
        'DeleteAny',
        'Restore',
        'ForceDelete',
        'ForceDeleteAny',
        'RestoreAny',
        'Replicate',
        'Reorder',
    ];

    /**
     * @var list<string>
     */
    public const RESOURCE_MODELS = [
        'AcademicYear',
        'ClassLevel',
        'Classroom',
        'Dudi',
        'Journal',
        'LeaveRequest',
        'Major',
        'PklAssessment',
        'PklJournal',
        'PklMonitoringReport',
        'PklPlacement',
        'Role',
        'Rombel',
        'Room',
        'Schedule',
        'SchoolSession',
        'Subject',
        'SystemConfiguration',
        'User',
    ];

    /**
     * @var list<string>
     */
    public const PAGE_PERMISSIONS = [
        'View:AttendanceReport',
        'View:JournalHistory',
        'View:PklMonitoring',
        'View:StudentPromotion',
    ];

    /**
     * @var list<string>
     */
    public const WIDGET_PERMISSIONS = [
        'View:DudiStatsWidget',
        'View:DudiStudentsWidget',
        'View:HomeroomScheduleWidget',
        'View:HomeroomStatsWidget',
        'View:StatsOverviewWidget',
        'View:StudentAttendanceWidget',
        'View:SystemConfigWidget',
        'View:TeacherScheduleWidget',
        'View:TeacherStatsWidget',
        'View:UnfilledJournalAlertWidget',
        'View:UnfilledPklJournalAlertWidget',
        'View:UnfilledTeacherMonitoringAlertWidget',
        'View:WakaScheduleWidget',
        'View:WakaStatsWidget',
    ];

    /**
     * @var list<string>
     */
    public const CUSTOM_PERMISSIONS = [
        'lock_schedule',
        'toggle_cycle',
        'approve_leave_request',
        'validate_pkl_journal',
        'view_user_archive',
    ];

    /**
     * Permissions that are no longer managed by Shield and should be cleaned up.
     *
     * @var list<string>
     */
    public const OBSOLETE_PERMISSIONS = [
        'View:Dashboard',
    ];

    /**
     * @return list<string>
     */
    public static function resourcePermissions(string $model, ?array $methods = null): array
    {
        $methods ??= self::RESOURCE_METHODS;

        return array_map(
            static fn (string $method): string => "{$method}:{$model}",
            $methods
        );
    }

    /**
     * Complete list of every permission discovered by Filament Shield.
     *
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        $permissions = [];

        foreach (self::RESOURCE_MODELS as $model) {
            foreach (self::RESOURCE_METHODS as $method) {
                $permissions[] = "{$method}:{$model}";
            }
        }

        return array_values(array_unique([
            ...$permissions,
            ...self::PAGE_PERMISSIONS,
            ...self::WIDGET_PERMISSIONS,
            ...self::CUSTOM_PERMISSIONS,
        ]));
    }

    /**
     * Default baseline permissions for all standard roles.
     *
     * @return array<string, list<string>>
     */
    public static function defaultRolePermissions(): array
    {
        $allResourcePermissions = [];
        foreach (self::RESOURCE_MODELS as $model) {
            foreach (self::RESOURCE_METHODS as $method) {
                $allResourcePermissions[] = "{$method}:{$model}";
            }
        }

        $pklSupervisorPermissions = [
            'ViewAny:PklPlacement',
            'View:PklPlacement',
            'ViewAny:PklJournal',
            'View:PklJournal',
            'ViewAny:PklAssessment',
            'View:PklAssessment',
            'ViewAny:PklMonitoringReport',
            'View:PklMonitoringReport',
            'Create:PklMonitoringReport',
            'Update:PklMonitoringReport',
            'Delete:PklMonitoringReport',
            'View:PklMonitoring',
            'View:UnfilledTeacherMonitoringAlertWidget',
        ];

        return [
            'Super Admin' => array_values(array_unique([
                ...$allResourcePermissions,
                'View:AttendanceReport',
                'View:PklMonitoring',
                'View:StudentPromotion',
                'View:StatsOverviewWidget',
                'View:SystemConfigWidget',
                'View:UnfilledJournalAlertWidget',
                'View:WakaStatsWidget',
                'View:WakaScheduleWidget',
                'lock_schedule',
                'toggle_cycle',
                'approve_leave_request',
                'view_user_archive',
            ])),

            'Waka Kurikulum' => array_values(array_unique([
                'ViewAny:Journal',
                'View:Journal',
                'Reorder:Journal',
                'ViewAny:Schedule',
                'View:Schedule',
                'Create:Schedule',
                'Update:Schedule',
                'Delete:Schedule',
                'DeleteAny:Schedule',
                'Reorder:Schedule',
                ...self::resourcePermissions('User'),
                ...self::resourcePermissions('SchoolSession'),
                'ViewAny:Dudi',
                'View:Dudi',
                'Create:Dudi',
                'Update:Dudi',
                'Delete:Dudi',
                'DeleteAny:Dudi',
                'ViewAny:PklPlacement',
                'View:PklPlacement',
                'Create:PklPlacement',
                'Update:PklPlacement',
                'Delete:PklPlacement',
                'DeleteAny:PklPlacement',
                'ViewAny:PklJournal',
                'View:PklJournal',
                'ViewAny:PklAssessment',
                'View:PklAssessment',
                'ViewAny:PklMonitoringReport',
                'View:PklMonitoringReport',
                'lock_schedule',
                'toggle_cycle',
                'View:SystemConfigWidget',
                'View:WakaStatsWidget',
                'View:WakaScheduleWidget',
                'View:AttendanceReport',
                'View:PklMonitoring',
                'View:StudentPromotion',
            ])),

            'Guru' => array_values(array_unique([
                'ViewAny:AcademicYear',
                'View:AcademicYear',
                'ViewAny:Journal',
                'View:Journal',
                'Create:Journal',
                'Update:Journal',
                'ViewAny:Schedule',
                'View:Schedule',
                'Create:Schedule',
                'Update:Schedule',
                'Delete:Schedule',
                'View:UnfilledJournalAlertWidget',
                'View:TeacherStatsWidget',
                'View:TeacherScheduleWidget',
                'View:JournalHistory',
                'View:AttendanceReport',
                ...$pklSupervisorPermissions,
            ])),

            'Wali Kelas' => array_values(array_unique([
                'ViewAny:AcademicYear',
                'View:AcademicYear',
                'ViewAny:LeaveRequest',
                'View:LeaveRequest',
                'Update:LeaveRequest',
                'approve_leave_request',
                'View:AttendanceReport',
                'View:HomeroomStatsWidget',
                'View:HomeroomScheduleWidget',
                'ViewAny:Schedule',
                'View:Schedule',
                'ViewAny:Journal',
                'View:Journal',
                'Create:Journal',
                'Update:Journal',
                'View:UnfilledJournalAlertWidget',
                'View:TeacherScheduleWidget',
                'View:JournalHistory',
                ...$pklSupervisorPermissions,
            ])),

            'Guru BK' => [
                'ViewAny:AcademicYear',
                'View:AcademicYear',
                'ViewAny:LeaveRequest',
                'View:LeaveRequest',
                'Update:LeaveRequest',
                'approve_leave_request',
                'View:AttendanceReport',
                'View:HomeroomStatsWidget',
                'View:HomeroomScheduleWidget',
                'ViewAny:Schedule',
                'View:Schedule',
            ],

            'Siswa' => [
                'ViewAny:AcademicYear',
                'View:AcademicYear',
                'ViewAny:LeaveRequest',
                'View:LeaveRequest',
                'Create:LeaveRequest',
                'View:StudentAttendanceWidget',
                'ViewAny:Schedule',
                'View:Schedule',
                'ViewAny:PklJournal',
                'View:PklJournal',
                'Create:PklJournal',
                'Update:PklJournal',
                'Delete:PklJournal',
                'ViewAny:PklAssessment',
                'View:PklAssessment',
                'View:UnfilledPklJournalAlertWidget',
            ],

            'Pembimbing Industri' => [
                'ViewAny:PklPlacement',
                'View:PklPlacement',
                'ViewAny:PklJournal',
                'View:PklJournal',
                'ViewAny:PklAssessment',
                'View:PklAssessment',
                'Create:PklAssessment',
                'Update:PklAssessment',
                'ViewAny:PklMonitoringReport',
                'View:PklMonitoringReport',
                'View:PklMonitoring',
                'View:DudiStatsWidget',
                'View:DudiStudentsWidget',
                'validate_pkl_journal',
            ],
        ];
    }

    /**
     * Newly transitioned (previously hardcoded) permissions to safely backfill
     * onto already-configured production roles without touching earlier customizations.
     *
     * @return array<string, list<string>>
     */
    public static function newlyTransitionedRolePermissions(): array
    {
        $pklSupervisorPermissions = [
            'ViewAny:PklPlacement',
            'View:PklPlacement',
            'ViewAny:PklJournal',
            'View:PklJournal',
            'ViewAny:PklAssessment',
            'View:PklAssessment',
            'ViewAny:PklMonitoringReport',
            'View:PklMonitoringReport',
            'Create:PklMonitoringReport',
            'Update:PklMonitoringReport',
            'Delete:PklMonitoringReport',
            'View:PklMonitoring',
            'View:UnfilledTeacherMonitoringAlertWidget',
        ];

        return [
            'Super Admin' => array_values(array_unique([
                ...self::resourcePermissions('ClassLevel'),
                ...self::resourcePermissions('Major'),
                ...self::resourcePermissions('Rombel'),
                ...self::resourcePermissions('SchoolSession'),
                ...self::resourcePermissions('Dudi'),
                ...self::resourcePermissions('PklPlacement'),
                ...self::resourcePermissions('PklJournal'),
                ...self::resourcePermissions('PklAssessment'),
                ...self::resourcePermissions('PklMonitoringReport'),
                'View:PklMonitoring',
                'View:StudentPromotion',
                'View:StatsOverviewWidget',
                'View:WakaScheduleWidget',
                'view_user_archive',
            ])),

            'Waka Kurikulum' => [
                'ViewAny:Dudi',
                'View:Dudi',
                'Create:Dudi',
                'Update:Dudi',
                'Delete:Dudi',
                'DeleteAny:Dudi',
                'ViewAny:PklPlacement',
                'View:PklPlacement',
                'Create:PklPlacement',
                'Update:PklPlacement',
                'Delete:PklPlacement',
                'DeleteAny:PklPlacement',
                'ViewAny:PklJournal',
                'View:PklJournal',
                'ViewAny:PklAssessment',
                'View:PklAssessment',
                'ViewAny:PklMonitoringReport',
                'View:PklMonitoringReport',
                'View:PklMonitoring',
                'View:StudentPromotion',
            ],

            'Guru' => $pklSupervisorPermissions,

            'Wali Kelas' => $pklSupervisorPermissions,

            'Siswa' => [
                'ViewAny:PklJournal',
                'View:PklJournal',
                'Create:PklJournal',
                'Update:PklJournal',
                'Delete:PklJournal',
                'ViewAny:PklAssessment',
                'View:PklAssessment',
                'View:UnfilledPklJournalAlertWidget',
            ],

            'Pembimbing Industri' => self::defaultRolePermissions()['Pembimbing Industri'],
        ];
    }
}
