<?php

namespace App\Filament\Concerns;

trait PreservesListPaginationOnRedirect
{
    protected function getRedirectUrl(): string
    {
        $indexUrl = $this->getResource()::getUrl('index');

        if (filled($this->previousUrl)) {
            $previousHost = parse_url($this->previousUrl, PHP_URL_HOST);
            $indexHost = parse_url($indexUrl, PHP_URL_HOST);
            $previousPath = rtrim((string) parse_url($this->previousUrl, PHP_URL_PATH), '/');
            $indexPath = rtrim((string) parse_url($indexUrl, PHP_URL_PATH), '/');

            $sameHost = $previousHost === null || $indexHost === null || strcasecmp($previousHost, $indexHost) === 0;

            if ($sameHost && $previousPath !== '' && $previousPath === $indexPath) {
                return $this->previousUrl;
            }
        }

        return $indexUrl;
    }
}
