<?php

namespace App\Data\Analytics;

use App\Data\BaseData;

/**
 * One public-profile visit, classified (ADR-AV): where it came from, the
 * visitor's country and device, and a one-day visitor fingerprint. Built from
 * the request by App\Support\VisitSource and carried by TalentProfileViewed.
 */
class ProfileVisitData extends BaseData
{
    public function __construct(
        /** internal | direct | external */
        public string $channel,
        /** fama_feed, fama_search, facebook, instagram, google, direct, other … */
        public string $source,
        public ?string $referrerHost,
        public ?string $country,
        public ?string $device,
        public string $visitorHash,
        /** Crawlers and link-preview fetchers are never recorded. */
        public bool $isBot,
    ) {}
}
