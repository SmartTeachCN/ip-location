<?php

namespace FFans\IpLocation\Api;

use Flarum\Api\Serializer\ForumSerializer;
use FFans\IpLocation\Contract\LocationResolverInterface;

class ForumResourceFields
{
    public function __construct(protected LocationResolverInterface $resolver)
    {
    }

    public function __invoke(ForumSerializer $serializer): array
    {
        if (! $serializer->getActor()->isAdmin()) {
            return [];
        }

        $status = $this->resolver->databaseStatus();

        return [
            'ffansIpLocationDatabaseReadyV4' => $status['ipv4']['ready'],
            'ffansIpLocationDatabaseReadyV6' => $status['ipv6']['ready'],
        ];
    }
}
