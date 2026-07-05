<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;
use Spatie\DbDumper\Compressors\GzipCompressor;

$backupFailureChannels = env('BACKUP_NOTIFY_EMAIL') ? ['mail'] : [];

return [

    'backup' => [
        'name' => env('APP_NAME', 'simutu'),

        'source' => [
            'files' => [
                // Hanya backup storage/app — code ada di git, tidak perlu ikut
                'include' => [
                    storage_path('app'),
                ],

                'exclude' => [
                    storage_path('app/backup-temp'),
                    storage_path('framework'),
                ],

                'follow_links' => false,
                'ignore_unreadable_directories' => true,
                'relative_path' => null,
            ],

            'databases' => [
                'pgsql',
            ],
        ],

        'database_dump_binary_path' => env('DB_DUMP_BINARY_PATH', '/usr/bin/'),

        'database_dump_compressor' => GzipCompressor::class,

        'database_dump_file_timestamp_format' => null,

        'database_dump_filename_base' => 'database',

        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',

            'disks' => [
                'local',
            ],

            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        'encryption' => 'default',

        'verify_backup' => true,

        'tries' => 2,

        'retry_delay' => 60,
    ],

    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class    => $backupFailureChannels,
            UnhealthyBackupWasFoundNotification::class => $backupFailureChannels,
            CleanupHasFailedNotification::class   => $backupFailureChannels,
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class  => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            'to' => env('BACKUP_NOTIFY_EMAIL', env('MAIL_FROM_ADDRESS')),

            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'backup@simutu.local'),
                'name'    => env('MAIL_FROM_NAME', 'SIMUTU Backup'),
            ],
        ],

        'slack' => [
            'webhook_url' => '',
            'channel'     => null,
            'username'    => null,
            'icon'        => null,
        ],

        'discord' => [
            'webhook_url' => '',
            'username'    => '',
            'avatar_url'  => '',
        ],

        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    'monitor_backups' => [
        [
            'name'  => env('APP_NAME', 'simutu'),
            'disks' => ['local'],
            'health_checks' => [
                MaximumAgeInDays::class          => 2,
                MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days'                      => 7,
            'keep_daily_backups_for_days'                    => 30,
            'keep_weekly_backups_for_weeks'                  => 8,
            'keep_monthly_backups_for_months'                => 4,
            'keep_yearly_backups_for_years'                  => 2,
            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],

        'tries'       => 1,
        'retry_delay' => 0,
    ],

];
