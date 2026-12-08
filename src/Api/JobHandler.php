<?php

namespace Symbiote\QueuedJobs\Api;

use SilverStripe\Admin\Api\ApiController;
use SilverStripe\Admin\Api\ApiException;
use SilverStripe\Admin\Api\RecordResolver;
use SilverStripe\Admin\Api\ResourceHandler;
use SilverStripe\Admin\AdminRootController;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Security;
use Symbiote\QueuedJobs\DataObjects\QueuedJobDescriptor;
use Symbiote\QueuedJobs\Services\QueuedJob;

/**
 * Serves /admin/api/admin/jobs/<id> and /admin/api/admin/jobs/<id>/result for the user who started the job.
 */
class JobHandler implements ResourceHandler
{
    private const STATUSES = [
        QueuedJob::STATUS_NEW => 'queued',
        QueuedJob::STATUS_WAIT => 'queued',
        QueuedJob::STATUS_PAUSED => 'queued',
        QueuedJob::STATUS_INIT => 'running',
        QueuedJob::STATUS_RUN => 'running',
        QueuedJob::STATUS_COMPLETE => 'complete',
        QueuedJob::STATUS_BROKEN => 'failed',
        QueuedJob::STATUS_CANCELLED => 'cancelled',
    ];

    public function handleApiRequest(HTTPRequest $request, string $rest, ApiController $controller): HTTPResponse
    {
        $parts = $rest === '' ? [] : explode('/', $rest);
        $isResult = count($parts) === 2 && $parts[1] === 'result';
        if (!$request->isGET() || !$parts || count($parts) > 2 || (count($parts) === 2 && !$isResult)) {
            throw RecordResolver::singleton()->createNotFound();
        }
        $descriptor = $this->findDescriptor($parts[0]);
        if (!$isResult) {
            return $controller->jsonSuccess(200, $this->createBody($descriptor))->addHeader('Cache-Control', 'private');
        }
        if ($this->createStatus($descriptor) !== 'complete') {
            throw new ApiException(409, 'job_not_complete', 'The job has not finished.');
        }
        $path = $this->findResultPath($descriptor);
        if (!$path) {
            throw RecordResolver::singleton()->createNotFound();
        }
        $contentType = Injector::inst()->create($descriptor->Implementation)->getResultContentType();
        $extension = str_contains($contentType, 'json') ? 'json' : 'csv';
        $filename = 'export-' . $descriptor->ID . '.' . $extension;
        return HTTPResponse::create(file_get_contents($path), 200)
            ->addHeader('Content-Type', $contentType)
            ->addHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->addHeader('Cache-Control', 'private');
    }

    public function createBody(QueuedJobDescriptor $descriptor): array
    {
        $self = $this->createLink($descriptor->ID);
        $links = ['self' => $self];
        $path = $this->createStatus($descriptor) === 'complete' ? $this->findResultPath($descriptor) : null;
        if ($path) {
            $links['result'] = $self . '/result';
            $target = is_a($descriptor->Implementation, ApiWorkJob::class, true)
                ? (json_decode(file_get_contents($path), true)['target'] ?? null)
                : null;
            if (is_string($target)) {
                $links['target'] = $target;
            }
        }
        return [
            'id' => (int) $descriptor->ID,
            'status' => $this->createStatus($descriptor),
            'progress' => ['processed' => (int) $descriptor->StepsProcessed, 'total' => (int) $descriptor->TotalSteps],
            'links' => $links,
        ];
    }

    public function createLink(int|string $id): string
    {
        return Controller::join_links(
            Director::baseURL(),
            AdminRootController::get_admin_route(),
            'api/admin/jobs',
            (string) $id
        );
    }

    private function createStatus(QueuedJobDescriptor $descriptor): string
    {
        return JobHandler::STATUSES[$descriptor->JobStatus] ?? 'queued';
    }

    private function findDescriptor(string $id): QueuedJobDescriptor
    {
        $member = Security::getCurrentUser();
        $descriptor = ctype_digit($id) && (int) $id > 0 ? QueuedJobDescriptor::get()->byID((int) $id) : null;
        if (!$descriptor || !$member || (string) $descriptor->RunAsID !== (string) $member->ID) {
            throw RecordResolver::singleton()->createNotFound();
        }
        return $descriptor;
    }

    private function findResultPath(QueuedJobDescriptor $descriptor): ?string
    {
        if (!is_a($descriptor->Implementation, ResultFileJob::class, true)) {
            return null;
        }
        $path = Injector::inst()->create($descriptor->Implementation)->getResultPath($descriptor->Signature);
        return is_file($path) ? $path : null;
    }
}
