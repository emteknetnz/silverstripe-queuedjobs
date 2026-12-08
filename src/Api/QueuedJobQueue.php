<?php

namespace Symbiote\QueuedJobs\Api;

use SilverStripe\Admin\Api\JobQueue;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;
use Symbiote\QueuedJobs\DataObjects\QueuedJobDescriptor;
use Symbiote\QueuedJobs\Services\QueuedJobService;

/**
 * Binds the admin JobQueue to queued jobs: queues an ApiWorkJob for the member and answers 202.
 */
class QueuedJobQueue implements JobQueue
{
    public function queue(string $workClass, array $data, Member $member): HTTPResponse
    {
        $job = Injector::inst()->create(ApiWorkJob::class)->configure($workClass, $data, $member);
        $id = QueuedJobService::singleton()->queueJob($job, null, $member->ID);
        $body = Injector::inst()->get(JobHandler::class)->createBody(QueuedJobDescriptor::get()->byID($id));
        return HTTPResponse::create(json_encode($body, JSON_UNESCAPED_SLASHES), 202)
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('Location', $body['links']['self']);
    }
}
