<?php

namespace FFans\IpLocation\Tests\integration;

use Flarum\Post\CommentPost;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use FFans\IpLocation\BackfillPostQuery;
use FFans\IpLocation\Job\RecalculateLocationsJob;
use FFans\IpLocation\LocationManager;
use FFans\IpLocation\PostLocation;
use FFans\IpLocation\Recalculation;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\DatabaseQueue;

class IpLocationApiTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ffans-ip-location');
        $this->prepareDatabase([
            'users' => [$this->normalUser()],
        ]);
    }

    /** @test */
    public function only_administrators_can_initialize_the_bundled_databases(): void
    {
        $forbiddenResponse = $this->send($this->request('POST', '/api/ffans-ip-location/database', [
            'authenticatedAs' => 2,
        ]));

        $this->assertSame(403, $forbiddenResponse->getStatusCode());

        $response = $this->send($this->request('POST', '/api/ffans-ip-location/database', [
            'authenticatedAs' => 1,
        ]));
        $document = json_decode((string) $response->getBody(), true);

        $this->assertSame(200, $response->getStatusCode(), json_encode($document));
        $this->assertSame([
            'ready' => true,
            'ipv4Ready' => true,
            'ipv6Ready' => true,
        ], $document);
    }

    /** @test */
    public function profile_location_can_be_disabled_independently(): void
    {
        $this->setting('ffans-ip-location.display_on_profile', '0');

        $profileResponse = $this->send($this->request('GET', '/api/users/1'));
        $profileDocument = json_decode((string) $profileResponse->getBody(), true);

        $this->assertSame(200, $profileResponse->getStatusCode(), json_encode($profileDocument));
        $this->assertArrayNotHasKey('ipLocation', $profileDocument['data']['attributes']);

        $forumResponse = $this->send($this->request('GET', '/api'));
        $forumDocument = json_decode((string) $forumResponse->getBody(), true);

        $this->assertSame(200, $forumResponse->getStatusCode(), json_encode($forumDocument));
        $this->assertFalse($forumDocument['data']['attributes']['ffansIpLocationDisplayOnProfile']);
    }

    /** @test */
    public function posting_from_the_test_loopback_address_records_a_private_result(): void
    {
        $this->setting('ffans-ip-location.show_unknown', '1');

        // Flarum 1.x delegates asynchronous queues to extensions.
        $this->database()->getSchemaBuilder()->create('queue_jobs', function (Blueprint $table) {
            $table->temporary();
            $table->increments('id');
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $container = $this->app()->getContainer();
        $queue = new DatabaseQueue($this->database(), 'queue_jobs');
        $queue->setContainer($container);
        $container->instance('flarum.queue.connection', $queue);

        $response = $this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => 1,
            'json' => [
                'data' => [
                    'type' => 'discussions',
                    'attributes' => [
                        'title' => 'Location test',
                        'content' => 'Test body',
                    ],
                ],
            ],
        ]));

        $document = json_decode((string) $response->getBody(), true);

        $this->assertSame(201, $response->getStatusCode(), json_encode($document));
        $this->assertSame('private', PostLocation::sole()->status);

        $firstPost = collect($document['included'] ?? [])->firstWhere('type', 'posts');
        $this->assertSame(['status' => 'private'], $firstPost['attributes']['ipLocation']);

        $guestResponse = $this->send($this->request('GET', '/api/discussions/'.$document['data']['id']));
        $guestDocument = json_decode((string) $guestResponse->getBody(), true);
        $guestFirstPost = collect($guestDocument['included'] ?? [])->firstWhere('type', 'posts');

        $this->assertSame(200, $guestResponse->getStatusCode(), json_encode($guestDocument));
        $this->assertSame(['status' => 'unknown'], $guestFirstPost['attributes']['ipLocation']);

        $adminProfileResponse = $this->send($this->request('GET', '/api/users/1', [
            'authenticatedAs' => 1,
        ]));
        $adminProfileDocument = json_decode((string) $adminProfileResponse->getBody(), true);

        $this->assertSame(200, $adminProfileResponse->getStatusCode(), json_encode($adminProfileDocument));
        $this->assertSame(['status' => 'private'], $adminProfileDocument['data']['attributes']['ipLocation']);

        $guestProfileResponse = $this->send($this->request('GET', '/api/users/1'));
        $guestProfileDocument = json_decode((string) $guestProfileResponse->getBody(), true);

        $this->assertSame(200, $guestProfileResponse->getStatusCode(), json_encode($guestProfileDocument));
        $this->assertSame(['status' => 'unknown'], $guestProfileDocument['data']['attributes']['ipLocation']);

        $userIndexResponse = $this->send($this->request('GET', '/api/users', [
            'authenticatedAs' => 1,
        ]));
        $userIndexDocument = json_decode((string) $userIndexResponse->getBody(), true);

        $this->assertSame(200, $userIndexResponse->getStatusCode(), json_encode($userIndexDocument));

        foreach ($userIndexDocument['data'] as $userData) {
            $this->assertArrayNotHasKey('ipLocation', $userData['attributes']);
        }

        $location = PostLocation::sole();
        $location->status = 'failed';
        $location->save();

        $retried = $this->app()->getContainer()->make(LocationManager::class)->resolveForPost(CommentPost::findOrFail($location->post_id));

        $this->assertSame('private', $retried->status, 'Failed records should be retried without requiring --force.');

        $recalculateResponse = $this->send($this->request('POST', '/api/ffans-ip-location/recalculate', [
            'authenticatedAs' => 1,
            'json' => ['force' => true],
        ]));
        $recalculateDocument = json_decode((string) $recalculateResponse->getBody(), true);

        $this->assertSame(202, $recalculateResponse->getStatusCode(), json_encode($recalculateDocument));
        $this->assertSame('pending', $recalculateDocument['status']);
        $this->assertSame('database', $recalculateDocument['queueDriver']);
        $this->assertTrue($recalculateDocument['force']);
        $this->assertSame(1, $this->database()->table('queue_jobs')->count());

        $task = Recalculation::sole();
        (new RecalculateLocationsJob($task->id))->handle(
            $this->app()->getContainer()->make(LocationManager::class),
            $this->app()->getContainer()->make(BackfillPostQuery::class),
            $this->app()->getContainer()->make(Queue::class),
        );

        $statusResponse = $this->send($this->request('GET', '/api/ffans-ip-location/recalculate', [
            'authenticatedAs' => 1,
        ]));
        $statusDocument = json_decode((string) $statusResponse->getBody(), true);

        $this->assertSame(200, $statusResponse->getStatusCode(), json_encode($statusDocument));
        $this->assertSame('completed', $statusDocument['status']);
        $this->assertGreaterThanOrEqual(1, $statusDocument['processed']);

        $normalResponse = $this->send($this->request('POST', '/api/ffans-ip-location/recalculate', [
            'authenticatedAs' => 1,
        ]));
        $normalDocument = json_decode((string) $normalResponse->getBody(), true);

        $this->assertSame(202, $normalResponse->getStatusCode(), json_encode($normalDocument));
        $this->assertFalse($normalDocument['force']);
        $this->assertSame(0, $normalDocument['total']);

        $normalTask = Recalculation::query()->latest('id')->firstOrFail();
        (new RecalculateLocationsJob($normalTask->id))->handle(
            $this->app()->getContainer()->make(LocationManager::class),
            $this->app()->getContainer()->make(BackfillPostQuery::class),
            $this->app()->getContainer()->make(Queue::class),
        );

        $this->assertSame('completed', $normalTask->fresh()->status);
        $this->assertSame(0, $normalTask->fresh()->processed);

        $forbiddenResponse = $this->send($this->request('POST', '/api/ffans-ip-location/recalculate', [
            'authenticatedAs' => 2,
        ]));

        $this->assertSame(403, $forbiddenResponse->getStatusCode());
    }

    /** @test */
    public function profiles_ignore_hidden_comments_and_non_comment_events(): void
    {
        $this->prepareDatabase([
            'discussions' => [[
                'id' => 1, 'title' => 'Visibility', 'slug' => 'visibility',
                'created_at' => '2026-09-09 00:00:00', 'user_id' => 1,
            ]],
            'posts' => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'comment', 'created_at' => '2026-09-09 00:00:00'],
                ['id' => 2, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'discussionRenamed', 'created_at' => '2026-09-09 00:01:00'],
                ['id' => 3, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'comment', 'created_at' => '2026-09-09 00:02:00', 'hidden_at' => '2026-09-09 00:03:00'],
            ],
        ]);

        $query = $this->app()->getContainer()->make(BackfillPostQuery::class);
        $this->assertSame([1, 3], $query->query(true)->orderBy('id')->pluck('id')->all());

        foreach ([1 => 'US', 3 => 'JP'] as $id => $country) {
            $location = new PostLocation();
            $location->post_id = $id;
            $location->status = 'resolved';
            $location->country_code = $country;
            $location->resolved_at = '2026-09-09 00:04:00';
            $location->save();
        }

        $response = $this->send($this->request('GET', '/api/users/1'));
        $attributes = json_decode((string) $response->getBody(), true)['data']['attributes'];
        $this->assertSame(['status' => 'resolved', 'countryCode' => 'US'], $attributes['ipLocation']);
    }

    /** @test */
    public function legacy_special_region_rows_are_migrated_to_chinese_subdivisions(): void
    {
        $database = $this->database();
        $discussionId = $database->table('discussions')->insertGetId([
            'title' => 'Migration test', 'slug' => 'migration-test', 'user_id' => 1,
            'created_at' => '2026-09-09 00:00:00',
        ]);
        $locations = [];

        foreach ([
            ['HK', '香港', '香港特别行政区'],
            ['MO', '澳门', '澳门特别行政区'],
            ['TW', '台湾', '台湾省'],
        ] as $number => $location) {
            $postId = $database->table('posts')->insertGetId([
                'discussion_id' => $discussionId,
                'type' => 'comment',
                'created_at' => '2026-09-09 00:00:00',
                'number' => $number + 1,
                'user_id' => 1,
            ]);
            $locations[$postId] = $location;
        }

        foreach ($locations as $postId => [$code, $legacyName]) {
            $database->table('ffans_post_ip_locations')->insert([
                'post_id' => $postId,
                'status' => 'resolved',
                'country_code' => $code,
                'subdivision_code' => null,
                'country_name' => $legacyName,
                'subdivision_name' => null,
                'provider' => 'test',
                'database_version' => 'test',
                'resolved_at' => '2026-09-09 00:00:00',
                'created_at' => '2026-09-09 00:00:00',
                'updated_at' => '2026-09-09 00:00:00',
            ]);
        }

        $schema = $database->getSchemaBuilder();
        $migration = require dirname(__DIR__, 2).'/migrations/2026_09_09_000000_normalize_china_special_subdivision_codes.php';
        $migration['up']($schema);

        foreach ($locations as $postId => [$code, , $subdivisionName]) {
            $location = $database
                ->table('ffans_post_ip_locations')
                ->where('post_id', $postId)
                ->first();

            $this->assertSame('CN', $location->country_code);
            $this->assertSame($code, $location->subdivision_code);
            $this->assertSame('中国', $location->country_name);
            $this->assertSame($subdivisionName, $location->subdivision_name);
        }

        $migration['down']($schema);

        foreach ($locations as $postId => [$code, , $subdivisionName]) {
            $location = $database
                ->table('ffans_post_ip_locations')
                ->where('post_id', $postId)
                ->first();

            $this->assertSame($code, $location->country_code);
            $this->assertNull($location->subdivision_code);
            $this->assertSame($subdivisionName, $location->country_name);
            $this->assertNull($location->subdivision_name);
        }
    }
}
