<?php

namespace App\Drivers;

use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\PdfOptions;

class GotenbergWaitDriver extends GotenbergDriver
{
    public function __construct(
        array $config = [],
        private string $waitDelay = '0s',
        private ?string $waitExpression = null,
    ) {
        parent::__construct($config);
    }

    protected function buildFormFields(PdfOptions $options): array
    {
        $fields = parent::buildFormFields($options);

        if ($this->waitExpression) {
            $fields['waitForExpression'] = $this->waitExpression;
        }

        if ($this->waitDelay !== '0s') {
            $fields['waitDelay'] = $this->waitDelay;
        }

        return $fields;
    }
}
