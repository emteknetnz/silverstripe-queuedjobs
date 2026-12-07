<?php

namespace Symbiote\QueuedJobs\Api;

use Symbiote\QueuedJobs\Services\QueuedJob;

/**
 * A job that leaves a file behind, which the admin API serves at /admin/api/admin/jobs/<id>/result.
 */
interface ResultFileJob extends QueuedJob
{
    /**
     * @return string The path of the file, whether or not it exists
     */
    public function getResultPath(string $signature): string;

    public function getResultContentType(): string;
}
