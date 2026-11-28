<?php

namespace Database\Seeders\Concerns;

use Illuminate\Console\Command;

trait ReportsProgress
{
    /**
     * Seeders can be invoked without an artisan command, so the framework leaves the
     * command unset. Access it through a nullable guard rather than dereferencing it.
     */
    protected function consoleCommand(): ?Command
    {
        /** @var Command|null $command */
        $command = $this->command;

        return $command;
    }
}
