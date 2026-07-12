<?php

declare(strict_types=1);

namespace App\Data;

final readonly class ReportSignatureRequirements
{
    /**
     * @param  array<int, array{slot: string, label: string, code: string, message: string, user_id: int|null}>  $issues
     */
    public function __construct(public array $issues) {}

    public function isReady(): bool
    {
        return $this->issues === [];
    }

    public function message(): string
    {
        return collect($this->issues)
            ->map(fn (array $issue): string => '• '.$issue['message'])
            ->implode("\n");
    }
}
