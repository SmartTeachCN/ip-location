<?php

namespace FFans\IpLocation\Api;

use Flarum\Api\Serializer\PostSerializer;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;

class PostResourceFields
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected LocationDataSerializer $serializer,
    ) {
    }

    public function __invoke(PostSerializer $serializer, Post $post): array
    {
        if (! $post instanceof CommentPost || $this->settings->get('ffans-ip-location.enabled', '1') !== '1') {
            return [];
        }

        return ['ipLocation' => $this->serializer->serialize($post, $serializer->getActor())];
    }
}
