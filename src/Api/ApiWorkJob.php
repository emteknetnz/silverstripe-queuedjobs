<?php

namespace Symbiote\QueuedJobs\Api;

use InvalidArgumentException;
use SilverStripe\Admin\Api\JobWork;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;
use Symbiote\QueuedJobs\Services\AbstractQueuedJob;
use Symbiote\QueuedJobs\Services\QueuedJob;

/**
 * Runs one admin JobWork as the starting member and stores its result array as a JSON file.
 */
class ApiWorkJob extends AbstractQueuedJob implements ResultFileJob
{
    public function configure(string $workClass, array $data, Member $member): static
    {
        if (!is_a($workClass, JobWork::class, true)) {
            throw new InvalidArgumentException("$workClass is not a JobWork");
        }
        $this->WorkClass = $workClass;
        $this->Data = $data;
        $this->MemberID = (string) $member->ID;
        // A random value, because queueJob() returns the existing job of the same signature
        $this->Token = bin2hex(random_bytes(16));
        $this->totalSteps = 1;
        return $this;
    }

    public function getTitle()
    {
        return 'Run ' . ClassInfo::shortName($this->WorkClass);
    }

    public function getJobType()
    {
        return QueuedJob::QUEUED;
    }

    public function getSignature()
    {
        return md5(static::class . $this->Token);
    }

    public function getResultPath(string $signature): string
    {
        return ASSETS_PATH . "/.exports/$signature/result.json";
    }

    public function getResultContentType(): string
    {
        return 'application/json';
    }

    public function process()
    {
        $member = Member::get()->byID($this->MemberID);
        $work = Injector::inst()->get($this->WorkClass);
        $result = Member::actAs($member, fn () => $work->run((array) $this->Data, $member));
        $path = $this->getResultPath($this->getSignature());
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0770, true);
        }
        file_put_contents($path, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->currentStep = 1;
        $this->isComplete = true;
    }
}
