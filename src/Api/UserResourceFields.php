<?php

namespace FFans\IpLocation\Api;

use Flarum\Api\Serializer\UserSerializer;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;

class UserResourceFields
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected LocationDataSerializer $serializer,
    ) {
    }

    public function __invoke(UserSerializer $serializer, User $user): array
    {
        if ($serializer->getRequest()->getAttribute('routeName') !== 'users.show' || ! $this->isProfileDisplayEnabled()) {
            return [];
        }

        $actor = $serializer->getActor();
        $post = CommentPost::query()
            ->whereVisibleTo($actor)
            ->where('type', CommentPost::$type)
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return ['ipLocation' => $post ? $this->serializer->serialize($post, $actor) : null];
    }

    private function isProfileDisplayEnabled(): bool
    {
        return $this->settings->get('ffans-ip-location.enabled', '1') === '1'
            && $this->settings->get('ffans-ip-location.display_on_profile', '1') === '1';
    }
}
