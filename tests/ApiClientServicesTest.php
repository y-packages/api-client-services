<?php

declare(strict_types=1);

namespace YakNet\Api\Tests;

use PHPUnit\Framework\TestCase;
use YakNet\Api\Client;
use YakNet\Api\CloudDns;
use YakNet\Api\CloudDns\CheckPropagationRequest;
use YakNet\Api\CloudDns\CreateRecordRequest;
use YakNet\Api\CloudDns\CreateZoneRequest;
use YakNet\Api\CloudKms;
use YakNet\Api\CloudKms\EncryptRequest;
use YakNet\Api\CloudKv;
use YakNet\Api\CloudKv\PutKvEntryRequest;
use YakNet\Api\CloudMedia;
use YakNet\Api\CloudScheduler;
use YakNet\Api\CloudSecurity;
use YakNet\Api\CloudSecurity\PasswordAuditRequest;
use YakNet\Api\CloudTime;
use YakNet\Api\CloudTime\CronPreviewRequest;
use YakNet\Api\CloudWebhooks;
use YakNet\Api\Datastore;
use YakNet\Api\Datastore\UpsertDocumentRequest;
use YakNet\Api\DeviceIntel;
use YakNet\Api\DeviceIntel\DeviceParseRequest;
use YakNet\Api\Dlp;
use YakNet\Api\Dlp\DlpFinding;
use YakNet\Api\Dlp\InspectContentRequest;
use YakNet\Api\DomainIntel;
use YakNet\Api\DomainIntel\EmailValidateRequest;
use YakNet\Api\Exception\YakNetServiceException;
use YakNet\Api\Generator\DiscoveryGenerator;
use YakNet\Api\Http\MockTransport;
use YakNet\Api\Logging;
use YakNet\Api\Logging\WriteLogEntryRequest;
use YakNet\Api\Monitoring;
use YakNet\Api\PubSub;
use YakNet\Api\PubSub\PublishMessageRequest;
use YakNet\Api\ResourceManager;
use YakNet\Api\SecretManager;
use YakNet\Api\SmartLinks;
use YakNet\Api\SmartLinks\CreateSmartLinkRequest;
use YakNet\Api\Storage;
use YakNet\Api\Storage\Bucket;
use YakNet\Api\Storage\PutObjectRequest;
use YakNet\Api\TextUtils;
use YakNet\Api\TextUtils\SlugifyRequest;
use YakNet\Api\Totp;
use YakNet\Api\Totp\TotpEnrollRequest;
use YakNet\Api\Webhook\SignatureVerifier;

final class ApiClientServicesTest extends TestCase
{
    public function testClientSendsApiKeyAndHydratesStorageCollection(): void
    {
        $mock = (new MockTransport())->queueJson([
            'success' => true,
            'project' => 'yaknet-prod-1001',
            'buckets' => [
                [
                    'name' => 'media-assets',
                    'uri' => 'gs://media-assets',
                    'location' => 'tr-istanbul1',
                    'storage_class' => 'STANDARD',
                    'is_public' => true,
                    'objects_count' => 14,
                ],
                [
                    'name' => 'backups-archive',
                    'uri' => 'gs://backups-archive',
                    'location' => 'tr-ankara1',
                    'storage_class' => 'ARCHIVE',
                    'is_public' => false,
                    'objects_count' => 3,
                ],
            ],
        ]);

        $client = new Client([
            'api_key' => 'yk_live_test_secret_key',
            'application_name' => 'YakDocsPortal',
        ], $mock);

        $storage = new Storage($client);
        $response = $storage->buckets->listBuckets();

        $this->assertTrue($response->getSuccess());
        $this->assertCount(2, $response);

        $iterated = [];
        foreach ($response as $item) {
            $this->assertInstanceOf(Bucket::class, $item);
            $iterated[] = $item->getName();
        }
        $this->assertSame(['media-assets', 'backups-archive'], $iterated);

        $lastReq = $mock->getLastRequest();
        $this->assertNotNull($lastReq);
        $this->assertSame('GET', $lastReq['method']);
        $this->assertSame('https://developer-console.yakhub.com.tr/api/cloud/storage/buckets', $lastReq['url']);
        $this->assertSame('yk_live_test_secret_key', $lastReq['headers']['X-API-Key']);
        $this->assertStringContainsString('YakDocsPortal yaknet-api-php-client/', $lastReq['headers']['User-Agent']);
    }

    public function testStorageReservedPathExpansionPreservesNestedSlashes(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'bucket' => 'media-assets',
                'key' => 'reports/2026/11/summary.json',
                'size_bytes' => 18,
                'checksum_sha256' => 'abc123',
            ], 201)
            ->queueJson([
                'success' => true,
                'bucket' => 'media-assets',
                'key' => 'reports/2026/11/summary.json',
                'content' => '{"status":"ready"}',
            ]);

        $storage = new Storage(new Client(['apiKey' => 'yk_live_demo'], $mock));

        $req = (new PutObjectRequest())
            ->setKey('reports/2026/11/summary.json')
            ->setContent('{"status":"ready"}')
            ->setMimeType('application/json');

        $putRes = $storage->objects->insert('media-assets', $req);
        $this->assertSame('reports/2026/11/summary.json', $putRes->getKey());

        $getRes = $storage->objects->get('media-assets', 'reports/2026/11/summary.json');
        $this->assertSame('{"status":"ready"}', $getRes->getContent());

        $lastReq = $mock->getLastRequest();
        $this->assertNotNull($lastReq);
        $this->assertSame(
            'https://developer-console.yakhub.com.tr/api/cloud/storage/buckets/media-assets/objects/reports/2026/11/summary.json',
            $lastReq['url']
        );
    }

    public function testDatastoreSecretManagerPubSubAndKvServices(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'id' => 'user_42',
                'collection' => 'profiles',
                'data' => ['plan' => 'enterprise'],
            ], 201)
            ->queueJson([
                'success' => true,
                'secret' => 'SMTP_PASSWORD',
                'version' => 3,
                'payload' => 's3cr3t-smtp-val',
            ])
            ->queueJson([
                'success' => true,
                'topic' => 'orders.created',
                'message_id' => 'uuid-9001',
                'delivery_status' => 'delivered',
            ], 201)
            ->queueJson([
                'success' => true,
                'key' => 'feature.new_checkout',
                'type' => 'boolean',
                'value' => true,
            ]);

        $client = new Client([], $mock);
        $client->setClientCredentials('client-id-1', 'client-secret-1');

        // 1. Datastore
        $datastore = new Datastore($client);
        $doc = $datastore->documents->upsert('profiles', 'user_42', new UpsertDocumentRequest([
            'data' => ['plan' => 'enterprise'],
        ]));
        $this->assertSame('user_42', $doc->getId());
        $this->assertSame(['plan' => 'enterprise'], $doc->getData());

        // 2. Secret Manager
        $secrets = new SecretManager($client);
        $accessed = $secrets->secrets->access('SMTP_PASSWORD', ['version' => '3']);
        $this->assertSame('s3cr3t-smtp-val', $accessed->getPayload());
        $this->assertSame(3, $accessed->getVersion());

        // 3. Pub/Sub
        $pubsub = new PubSub($client);
        $pubRes = $pubsub->topics->publish('orders.created', new PublishMessageRequest([
            'message' => ['order_id' => 551],
            'attributes' => ['region' => 'TR'],
        ]));
        $this->assertSame('uuid-9001', $pubRes->getMessageId());

        // 4. Cloud KV
        $kv = new CloudKv($client);
        $kvRes = $kv->entries->put('feature.new_checkout', new PutKvEntryRequest([
            'type' => 'boolean',
            'value' => true,
        ]));
        $this->assertTrue($kvRes->getValue());
    }

    public function testSmartLinksMonitoringSchedulerLoggingWebhooksAndResourceManagerInstantiateCleanly(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'link' => ['slug' => 'kampanya', 'short_url' => 'https://developer-console.yakhub.com.tr/s/kampanya'],
            ], 201)
            ->queueJson([
                'success' => true,
                'entry' => ['id' => 11, 'action' => 'auth.login', 'severity' => 'INFO'],
            ], 201)
            ->queueJson([
                'success' => true,
                'project' => [
                    'id' => 1,
                    'project_number' => '491000007919',
                    'slug' => 'yaknet-core',
                    'usage' => ['buckets_count' => 2],
                ],
            ]);

        $client = new Client(['apiKey' => 'yk_live_all'], $mock);

        $links = new SmartLinks($client);
        $createdLink = $links->links->create(new CreateSmartLinkRequest([
            'destination_url' => 'https://yakhub.com.tr',
            'slug' => 'kampanya',
        ]));
        $this->assertSame('kampanya', $createdLink->getLink()?->getSlug());

        $logging = new Logging($client);
        $logRes = $logging->entries->write(new WriteLogEntryRequest([
            'action' => 'auth.login',
            'summary' => 'Kullanıcı giriş yaptı',
            'severity' => 'INFO',
        ]));
        $this->assertSame(11, $logRes->getEntry()?->getId());

        $rm = new ResourceManager($client);
        $proj = $rm->projects->get();
        $this->assertSame('yaknet-core', $proj->getProject()?->getSlug());
        $this->assertSame(2, $proj->getProject()?->getUsage()?->getBucketsCount());

        // Ensure remaining service classes instantiate with typed resources
        $this->assertSame('monitoring', (new Monitoring($client))->serviceName);
        $this->assertSame('cloudscheduler', (new CloudScheduler($client))->serviceName);
        $this->assertSame('cloudwebhooks', (new CloudWebhooks($client))->serviceName);
    }

    public function testHttpErrorsThrowStructuredYakNetServiceException(): void
    {
        $mock = (new MockTransport())->queueJson([
            'success' => false,
            'error' => "Bu API anahtarı 'secrets' servisi için yetkilendirilmemiş.",
        ], 403);

        $secrets = new SecretManager(new Client(['apiKey' => 'yk_live_restricted'], $mock));

        $this->expectException(YakNetServiceException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage("Bu API anahtarı 'secrets' servisi için yetkilendirilmemiş.");

        $secrets->secrets->listSecrets();
    }

    public function testWebhookSignatureVerifierValidatesHmacSha256(): void
    {
        $payload = '{"event":"storage.object.finalized","bucket":"assets"}';
        $secret = 'whsec_yaknet_test_secret_99';

        $header = SignatureVerifier::sign($payload, $secret);
        $this->assertTrue(SignatureVerifier::verify($payload, $header, $secret));
        $this->assertFalse(SignatureVerifier::verify($payload, 'sha256=invalid', $secret));
    }

    public function testUtilityMicroservicesKmsDlpTotpSecurityDomainMediaDeviceTextAndTime(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'project' => 'yaknet-core',
                'key_name' => 'billing-key',
                'algorithm' => 'XCHACHA20-POLY1305-IETF',
                'ciphertext' => 'ykms:v1:encryptedpayload',
            ])
            ->queueJson([
                'success' => true,
                'has_sensitive_data' => true,
                'risk_level' => 'HIGH',
                'findings_count' => 1,
                'findings' => [
                    ['info_type' => 'TR_TCKN', 'likelihood' => 'VERY_LIKELY', 'quote_masked' => '10*******46', 'offset' => 5, 'length' => 11],
                ],
            ])
            ->queueJson([
                'success' => true,
                'secret' => 'JBSWY3DPEHPK3PXP',
                'otpauth_uri' => 'otpauth://totp/YakNet:user@yakhub.com.tr?secret=JBSWY3DPEHPK3PXP',
                'recovery_codes' => ['ABCD-1234'],
            ])
            ->queueJson([
                'success' => true,
                'score' => 4,
                'strength' => 'VERY_STRONG',
                'entropy_bits' => 94.5,
                'charsets' => ['lowercase' => true, 'uppercase' => true, 'digits' => true, 'symbols' => true],
            ])
            ->queueJson([
                'success' => true,
                'email' => 'temp@mailinator.com',
                'is_disposable' => true,
                'verdict' => 'DISPOSABLE',
            ])
            ->queueJson([
                'success' => true,
                'label' => 'build',
                'message' => 'passing',
                'svg' => '<svg></svg>',
            ])
            ->queueJson([
                'success' => true,
                'device_type' => 'desktop',
                'os_name' => 'Windows',
                'browser_name' => 'Chrome',
                'is_desktop' => true,
            ])
            ->queueJson([
                'success' => true,
                'slug' => 'yaknet-gelistirici-konsolu',
                'length' => 26,
            ])
            ->queueJson([
                'success' => true,
                'valid' => true,
                'timezone' => 'Europe/Istanbul',
                'next_runs' => ['2026-11-09T09:00:00+03:00'],
            ]);

        $client = new Client(['apiKey' => 'yk_live_micro'], $mock);

        // 1. Cloud KMS
        $kms = new CloudKms($client);
        $enc = $kms->cryptoKeys->encrypt('billing-key', new EncryptRequest(['plaintext' => 'gizli-veri']));
        $this->assertSame('ykms:v1:encryptedpayload', $enc->getCiphertext());

        // 2. Cloud DLP (Collection iteration over DlpFinding)
        $dlp = new Dlp($client);
        $inspected = $dlp->content->inspect(new InspectContentRequest(['text' => 'TCKN 10000000146']));
        $this->assertTrue($inspected->getHasSensitiveData());
        $this->assertCount(1, $inspected);
        foreach ($inspected as $finding) {
            $this->assertInstanceOf(DlpFinding::class, $finding);
            $this->assertSame('TR_TCKN', $finding->getInfoType());
        }

        // 3. Cloud TOTP
        $totp = new Totp($client);
        $enrolled = $totp->authenticator->enroll(new TotpEnrollRequest(['account_name' => 'user@yakhub.com.tr']));
        $this->assertSame('JBSWY3DPEHPK3PXP', $enrolled->getSecret());

        // 4. Cloud Security
        $security = new CloudSecurity($client);
        $audit = $security->passwords->audit(new PasswordAuditRequest(['password' => 'CokGuclu!Parola#2026_YakNet']));
        $this->assertSame('VERY_STRONG', $audit->getStrength());
        $this->assertTrue($audit->getCharsets()?->getSymbols());

        // 5. Domain Intel
        $domainIntel = new DomainIntel($client);
        $mailRes = $domainIntel->email->validate(new EmailValidateRequest(['email' => 'temp@mailinator.com']));
        $this->assertTrue($mailRes->getIsDisposable());
        $this->assertSame('DISPOSABLE', $mailRes->getVerdict());

        // 6. Cloud Media
        $media = new CloudMedia($client);
        $badge = $media->badges->generate(['label' => 'build', 'message' => 'passing']);
        $this->assertSame('passing', $badge->getMessage());

        // 7. Device Intel
        $deviceIntel = new DeviceIntel($client);
        $parsedUa = $deviceIntel->userAgent->parse(new DeviceParseRequest(['user_agent' => 'Mozilla/5.0 Chrome/130.0']));
        $this->assertSame('desktop', $parsedUa->getDeviceType());

        // 8. TextUtils
        $textUtils = new TextUtils($client);
        $slugRes = $textUtils->text->slugify(new SlugifyRequest(['text' => 'YakNet Geliştirici Konsolu']));
        $this->assertSame('yaknet-gelistirici-konsolu', $slugRes->getSlug());

        // 9. CloudTime
        $cloudTime = new CloudTime($client);
        $cronRes = $cloudTime->cron->preview(new CronPreviewRequest(['expression' => '0 9 * * 1']));
        $this->assertTrue($cronRes->getValid());
        $this->assertCount(1, $cronRes->getNextRuns() ?? []);
    }

    public function testCloudDnsServiceZonesRecordsAndPropagation(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'zone' => [
                    'id' => '1',
                    'name' => 'yakhub-zone',
                    'dns_name' => 'yakhub.com.tr.',
                    'records_count' => 2,
                ],
            ], 201)
            ->queueJson([
                'success' => true,
                'record' => [
                    'id' => '10',
                    'name' => 'api.yakhub.com.tr.',
                    'type' => 'A',
                    'ttl' => 300,
                    'rrdatas' => ['185.199.108.153'],
                ],
            ], 201)
            ->queueJson([
                'success' => true,
                'query' => ['name' => 'yakhub.com.tr', 'type' => 'A'],
                'resolvers' => [
                    'google' => ['provider' => 'Google Public DNS', 'resolved' => true, 'answers' => ['185.199.108.153']],
                ],
            ]);

        $dns = new CloudDns(new Client(['apiKey' => 'yk_live_dns'], $mock));

        $zone = $dns->zones->insert(new CreateZoneRequest([
            'name' => 'yakhub-zone',
            'dns_name' => 'yakhub.com.tr',
        ]));
        $this->assertSame('yakhub.com.tr.', $zone->getZone()?->getDnsName());

        $rec = $dns->records->insert('1', new CreateRecordRequest([
            'name' => 'api',
            'type' => 'A',
            'rrdatas' => ['185.199.108.153'],
        ]));
        $this->assertSame('A', $rec->getRecord()?->getType());

        $prop = $dns->propagation->check(new CheckPropagationRequest([
            'name' => 'yakhub.com.tr',
            'type' => 'A',
        ]));
        $this->assertTrue($prop->getSuccess());
    }

    public function testNewServicesYakopediaCloudArmorAndAuthenticator(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'provider' => 'Yakopedia',
                'query' => 'Galaksi',
                'count' => 1,
                'results' => [
                    [
                        'title' => 'Galaksi',
                        'pageid' => 12345,
                        'snippet' => 'Yıldız ve gaz kümesi',
                        'wordcount' => 450,
                        'yakopedia_url' => 'https://yakopedia.yakhub.com.tr/wiki/Galaksi',
                    ],
                ],
            ])
            ->queueJson([
                'success' => true,
                'challenge' => [
                    'algorithm' => 'SHA-256',
                    'challenge' => 'abc123pow',
                    'maxnumber' => 25000,
                    'salt' => 'random_salt',
                    'signature' => 'sig_xyz',
                    'expires_at' => '2026-11-14T12:00:00Z',
                ],
            ])
            ->queueJson([
                'success' => true,
                'prompt' => [
                    'id' => 'prompt-uuid-999',
                    'status' => 'pending',
                    'matching_number' => 42,
                    'challenge_numbers' => [42, 19, 87],
                    'expires_at' => '2026-11-14T12:03:00Z',
                    'created_at' => '2026-11-14T12:00:00Z',
                ],
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);

        // Yakopedia
        $yakopedia = new \YakNet\Api\Yakopedia($client);
        $search = $yakopedia->articles->search(['query' => 'Galaksi']);
        $this->assertTrue($search->getSuccess());
        $this->assertSame('Galaksi', $search->getResults()[0]?->getTitle());

        // Cloud Armor
        $armor = new \YakNet\Api\CloudArmor($client);
        $chal = $armor->challenges->create(new \YakNet\Api\CloudArmor\CreateChallengeRequest(['max_number' => 25000]));
        $this->assertTrue($chal->getSuccess());
        $this->assertSame('SHA-256', $chal->getChallenge()?->getAlgorithm());

        // Authenticator
        $auth = new \YakNet\Api\Authenticator($client);
        $prompt = $auth->prompts->dispatch(new \YakNet\Api\Authenticator\DispatchPromptRequest([
            'user_identifier' => 'enes@yakhub.com.tr',
            'device_name' => 'YakNet Test Client',
        ]));
        $this->assertTrue($prompt->getSuccess());
        $this->assertSame('prompt-uuid-999', $prompt->getPrompt()?->getId());
        $this->assertSame(42, $prompt->getPrompt()?->getMatchingNumber());
    }

    public function testYakTubeVideoPlatformService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'total' => 1,
                'data' => [
                    [
                        'id' => 101,
                        'uuid' => 'uuid-101',
                        'name' => 'YakNet Tanıtım',
                        'description' => 'YakTube video platformu',
                    ],
                ],
            ])
            ->queueJson([
                'id' => 101,
                'uuid' => 'uuid-101',
                'name' => 'YakNet Tanıtım',
                'description' => 'YakTube video platformu',
            ])
            ->queueJson([
                'categories' => ['1' => 'Müzik', '2' => 'Eğitim'],
            ])
            ->queueJson([
                'instance' => ['name' => 'YakTube'],
                'serverVersion' => '6.0.0',
            ])
            ->queueJson([
                'success' => true,
                'saved' => true,
                'query' => 'Erişilebilirlik',
                'history' => ['Erişilebilirlik'],
                'synced_at' => '2026-11-14T12:00:00Z',
            ])
            ->queueJson([
                'success' => true,
                'video_id' => '101',
                'count' => 2,
                'chapters' => [
                    ['chapter_index' => 1, 'timecode' => 0, 'formatted_timecode' => '00:00', 'title' => 'Giriş', 'deep_link_url' => 'https://yaktube.yakhub.com.tr/w/101?start=0s'],
                    ['chapter_index' => 2, 'timecode' => 95, 'formatted_timecode' => '01:35', 'title' => 'Canlı Demo', 'deep_link_url' => 'https://yaktube.yakhub.com.tr/w/101?start=95s'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'video_id' => '101',
                'title' => 'YakNet Tanıtım',
                'author_name' => 'YakNet',
                'provider_name' => 'YakTube',
                'width' => 640,
                'height' => 360,
                'embed_url' => 'https://yaktube.yakhub.com.tr/videos/embed/101',
                'responsive_html' => '<div><iframe src="https://yaktube.yakhub.com.tr/videos/embed/101"></iframe></div>',
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $yaktube = new \YakNet\Api\YakTube($client);

        // 1. Videos
        $videos = $yaktube->videos->listResource(['count' => 10]);
        $this->assertSame(1, $videos->getTotal());
        $this->assertSame('YakNet Tanıtım', $videos->getData()[0]?->getName());

        $video = $yaktube->videos->get('101');
        $this->assertSame(101, $video->getId());
        $this->assertSame('uuid-101', $video->getUuid());
        $this->assertSame('https://yaktube.yakhub.com.tr/videos/embed/uuid-101?autoplay=1&muted=1', $video->getEmbedUrl(['autoplay' => 1, 'muted' => 1]));
        $this->assertStringContainsString('<iframe title="YakNet Tanıtım" width="640" height="360"', $video->getEmbedHtml(640, 360));

        // 2. Categories
        $cats = $yaktube->categories->listResource();
        $this->assertIsArray($cats->getCategories());

        // 3. Instance
        $config = $yaktube->instance->config();
        $this->assertSame('6.0.0', $config->getServerVersion());

        // 4. Search History
        $histRes = $yaktube->searchHistory->add(new \YakNet\Api\YakTube\SearchHistoryAddRequest([
            'query' => 'Erişilebilirlik',
            'device_name' => 'SDK Test',
        ]));
        $this->assertTrue($histRes->getSuccess());
        $this->assertTrue($histRes->getSaved());
        $this->assertSame('Erişilebilirlik', $histRes->getQuery());

        // 5. Video Chapters & oEmbed
        $chapters = $yaktube->videos->chapters('101');
        $this->assertInstanceOf(\YakNet\Api\YakTube\VideoChaptersResponse::class, $chapters);
        $this->assertSame(2, $chapters->getCount());
        $this->assertSame('01:35', $chapters->getChapters()[1]->getFormattedTimecode());

        $oembed = $yaktube->videos->oembed('101', ['maxwidth' => 640]);
        $this->assertInstanceOf(\YakNet\Api\YakTube\VideoOembedResponse::class, $oembed);
        $this->assertSame('YakNet Tanıtım', $oembed->getTitle());
        $this->assertSame('https://yaktube.yakhub.com.tr/videos/embed/101', $oembed->getEmbedUrl());
    }

    public function testCloudFinanceService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'base' => 'TRY',
                'date' => '2026-11-14',
                'rates' => [
                    'USD' => ['buying' => 35.45, 'selling' => 35.52, 'name' => 'ABD Doları'],
                    'EUR' => ['buying' => 38.60, 'selling' => 38.68, 'name' => 'Euro'],
                    'TRY' => ['buying' => 1.0, 'selling' => 1.0, 'name' => 'Türk Lirası'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'from' => 'USD',
                'to' => 'TRY',
                'amount' => 100.0,
                'rate' => 35.52,
                'result' => 3552.0,
            ])
            ->queueJson([
                'success' => true,
                'valid' => true,
                'iban' => 'TR880006200511122233344455',
                'formatted' => 'TR88 0006 2005 1112 2233 3444 55',
                'country_code' => 'TR',
                'bank_code' => '00062',
                'bank_name' => 'Türkiye Garanti Bankası A.Ş.',
            ])
            ->queueJson([
                'success' => true,
                'type' => 'exclusive',
                'tax_rate' => 20.0,
                'base_amount' => 1000.0,
                'tax_amount' => 200.0,
                'total_amount' => 1200.0,
            ])
            ->queueJson([
                'success' => true,
                'valid' => true,
                'vkn' => '1234567890',
                'type' => 'corporate_tax_id',
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $finance = new \YakNet\Api\CloudFinance($client);

        // 1. Rates Latest
        $rates = $finance->rates->latest();
        $this->assertTrue($rates->getSuccess());
        $this->assertSame('TRY', $rates->getBase());

        // 2. Convert
        $convert = $finance->rates->convert(['from' => 'USD', 'to' => 'TRY', 'amount' => 100]);
        $this->assertTrue($convert->getSuccess());
        $this->assertSame(3552.0, $convert->getResult());

        // 3. IBAN Validate
        $iban = $finance->iban->validate(new \YakNet\Api\CloudFinance\IbanValidateRequest([
            'iban' => 'TR880006200511122233344455',
        ]));
        $this->assertTrue($iban->getSuccess());
        $this->assertTrue($iban->getValid());
        $this->assertSame('00062', $iban->getBankCode());

        // 4. Tax Calculate
        $tax = $finance->tax->calculate(new \YakNet\Api\CloudFinance\TaxCalculateRequest([
            'amount' => 1000.0,
            'rate' => 20.0,
        ]));
        $this->assertTrue($tax->getSuccess());
        $this->assertSame(200.0, $tax->getTaxAmount());
        $this->assertSame(1200.0, $tax->getTotalAmount());

        // 5. VKN Validate
        $vkn = $finance->vkn->validate(new \YakNet\Api\CloudFinance\VknValidateRequest([
            'vkn' => '1234567890',
        ]));
        $this->assertTrue($vkn->getSuccess());
        $this->assertTrue($vkn->getValid());
    }

    public function testYakHubService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'version' => '1.22.0+dev-yakhub',
            ])
            ->queueJson([
                'ok' => true,
                'data' => [
                    [
                        'id' => 101,
                        'name' => 'yaknet-core',
                        'full_name' => 'yaknet/yaknet-core',
                        'description' => 'YakNet Core Monorepo',
                        'private' => false,
                        'fork' => false,
                        'stars_count' => 42,
                        'html_url' => 'https://yakhub.com.tr/yaknet/yaknet-core',
                    ],
                ],
            ])
            ->queueJson([
                'id' => 101,
                'name' => 'yaknet-core',
                'full_name' => 'yaknet/yaknet-core',
                'private' => false,
                'clone_url' => 'https://yakhub.com.tr/yaknet/yaknet-core.git',
            ])
            ->queueJson([
                'platform' => [
                    'name' => 'YakHub',
                    'version' => '2.5.0',
                    'uptime' => '4h12m0s',
                    'uptime_seconds' => 15120,
                ],
                'runtime' => [
                    'go_version' => 'go1.24.1',
                    'os' => 'windows',
                    'arch' => 'amd64',
                    'num_cpu' => 16,
                    'num_goroutine' => 48,
                ],
                'perf_guard' => [
                    'status' => 'healthy',
                    'heap_alloc_mb' => 64.5,
                    'num_goroutine' => 48,
                    'num_cpu' => 16,
                    'num_gc' => 12,
                    'warnings' => [],
                ],
                'services' => [
                    'database' => ['status' => 'operational', 'latency_ms' => 1],
                    'cache' => ['status' => 'operational', 'latency_ms' => 0],
                ],
                'security' => [
                    'csrf_protection' => true,
                    'install_locked' => true,
                ],
            ])
            ->queueJson([
                'platform' => ['name' => 'YakHub', 'version' => '2.5.0'],
                'status' => [
                    'database' => ['status' => 'operational', 'latency_ms' => 1],
                ],
            ])
            ->queueJson([
                'status' => 'healthy',
                'heap_alloc_mb' => 62.1,
                'num_goroutine' => 44,
                'num_cpu' => 16,
                'num_gc' => 13,
                'warnings' => [],
            ])
            ->queueJson([
                'repo' => 'yaknet/yaknet-core',
                'commit_sha' => '3282390abcdef',
                'empty' => false,
                'code_metrics' => [
                    'commit_sha' => '3282390abcdef',
                    'total_files' => 42,
                    'total_lines' => 5400,
                    'code_lines' => 4200,
                    'comment_lines' => 600,
                    'blank_lines' => 600,
                    'formatted_total' => '5.4k',
                ],
                'health' => [
                    'score' => 95,
                    'grade' => 'A',
                ],
            ])
            ->queueJson([
                'repo' => 'yaknet/yaknet-core',
                'commit_count' => 8,
                'markdown' => "## Features\n- Add 6 YakHub platform modules",
            ])
            ->queueJson([
                'repo' => 'yaknet/yaknet-core',
                'empty' => false,
                'files_scanned' => 42,
                'secrets_found' => [
                    [
                        'file' => '.env.example',
                        'rule_id' => 'generic-api-key',
                        'rule_name' => 'Generic API Key',
                        'severity' => 'low',
                        'line_number' => 12,
                        'masked_value' => 'yk_l****99',
                    ],
                ],
            ])
            ->queueJson([
                ['id' => 1, 'name' => 'yaknet/api-client-services', 'type' => 'composer', 'version' => '1.10.0'],
            ])
            ->queueJson([
                'id' => 77,
                'title' => 'ci-deploy',
                'key_type' => 'deploy_token',
                'token' => 'yk_deploy_secret_123',
                'read_only' => true,
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $yakhub = new \YakNet\Api\YakHub($client);

        // 1. Miscellaneous: getVersion
        $ver = $yakhub->miscellaneous->getVersion();
        $this->assertInstanceOf(\YakNet\Api\YakHub\ServerVersion::class, $ver);
        $this->assertSame('1.22.0+dev-yakhub', $ver->getVersion());

        // 2. Repository: repoSearch
        $search = $yakhub->repository->repoSearch(['q' => 'yaknet']);
        $this->assertInstanceOf(\YakNet\Api\YakHub\SearchResults::class, $search);
        $this->assertTrue($search->getOk());
        $this->assertCount(1, $search);
        $repos = $search->getData();
        $this->assertNotNull($repos);
        $this->assertSame('yaknet-core', $repos[0]->getName());
        $this->assertSame(42, $repos[0]->getStarsCount());

        // 3. Repository: repoGet
        $repo = $yakhub->repository->repoGet('yaknet', 'yaknet-core');
        $this->assertInstanceOf(\YakNet\Api\YakHub\Repository::class, $repo);
        $this->assertSame('yaknet-core', $repo->getName());
        $this->assertSame('https://yakhub.com.tr/yaknet/yaknet-core.git', $repo->getCloneUrl());

        // 4. New YakHub System Telemetry & PerfGuard endpoints
        $status = $yakhub->miscellaneous->getYakHubStatus();
        $this->assertInstanceOf(\YakNet\Api\YakHub\StatusReport::class, $status);
        $this->assertSame('YakHub', $status->getPlatform()?->getName());
        $this->assertSame('healthy', $status->getPerfGuard()?->getStatus());
        $this->assertSame(48, $status->getRuntime()?->getNumGoroutine());

        $health = $yakhub->miscellaneous->getYakHubHealth();
        $this->assertInstanceOf(\YakNet\Api\YakHub\YakHubHealthResponse::class, $health);
        $this->assertSame('2.5.0', $health->getPlatform()?->getVersion());

        $perf = $yakhub->miscellaneous->getYakHubPerf();
        $this->assertInstanceOf(\YakNet\Api\YakHub\Report::class, $perf);
        $this->assertSame('healthy', $perf->getStatus());
        $this->assertSame(16, $perf->getNumCpu());

        // 5. New YakHub Repository Insights, Changelog & Security Scan endpoints
        $insights = $yakhub->repository->repoGetYakHubInsights('yaknet', 'yaknet-core', ['ref' => 'main']);
        $this->assertInstanceOf(\YakNet\Api\YakHub\YakHubRepoInsights::class, $insights);
        $this->assertSame(4200, $insights->getCodeMetrics()?->getCodeLines());
        $this->assertSame(95, $insights->getHealth()?->getScore());

        $changelog = $yakhub->repository->repoGetYakHubChangelog('yaknet', 'yaknet-core', ['limit' => 10]);
        $this->assertInstanceOf(\YakNet\Api\YakHub\YakHubRepoChangelog::class, $changelog);
        $this->assertSame(8, $changelog->getCommitCount());

        $secScan = $yakhub->repository->repoGetYakHubSecurityScan('yaknet', 'yaknet-core');
        $this->assertInstanceOf(\YakNet\Api\YakHub\YakHubRepoSecurityScan::class, $secScan);
        $this->assertSame(42, $secScan->getFilesScanned());
        $secrets = $secScan->getSecretsFound();
        $this->assertNotNull($secrets);
        $this->assertSame('generic-api-key', $secrets[0]->getRuleId());

        // 6. Newly synced YakHub routes: adminListPackages & repoCreateDeployToken
        $packages = $yakhub->admin->adminListPackages(['page' => 1, 'limit' => 20, 'type' => 'composer']);
        $this->assertIsArray($packages);
        $this->assertSame('yaknet/api-client-services', $packages[0]['name']);

        $deployToken = $yakhub->repository->repoCreateDeployToken(
            'yaknet',
            'yaknet-core',
            new \YakNet\Api\YakHub\CreateDeployKeyTokenOption([
                'title' => 'ci-deploy',
                'read_only' => true,
            ])
        );
        $this->assertInstanceOf(\YakNet\Api\YakHub\DeployKey::class, $deployToken);
        $this->assertSame('deploy_token', $deployToken->getKeyType());
        $this->assertSame('yk_deploy_secret_123', $deployToken->getToken());
    }

    public function testPoetryService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'count' => 1,
                'poems' => [
                    [
                        'id' => 1,
                        'title' => 'Ruhun Teninde Mühürlü Hürriyet',
                        'slug' => 'ruhun-teninde-muhurlu-hurriyet',
                        'summary' => 'Felsefi ve varoluşsal mısralar.',
                        'content' => 'Gözlerin gözlerime değince...',
                        'likes' => 10,
                    ],
                ],
            ])
            ->queueJson([
                'success' => true,
                'date' => '2026-11-15',
                'poem_of_the_day' => [
                    'id' => 1,
                    'title' => 'Günün Şiiri',
                    'slug' => 'gunun-siiri',
                ],
                'verse_of_the_day' => [
                    'verse' => 'Karanlık gecede parlayan kandil / Gönül dergâhında bir ince ses.',
                    'poem_title' => 'Günün Şiiri',
                    'poem_id' => 1,
                ],
            ])
            ->queueJson([
                'success' => true,
                'found' => true,
                'kelime' => 'vuslat',
                'koken' => 'Arapça',
                'anlamlar' => [
                    [
                        'anlam_sira' => 1,
                        'anlam' => 'Kavuşma, ulaşma.',
                        'ozellikler' => ['isim', 'edebiyat'],
                        'ornekler' => [
                            ['ornek' => 'Vuslat artık pek uzak bir ihtimaldi.', 'yazar_vd' => 'Ahmet Haşim'],
                        ],
                    ],
                ],
            ])
            ->queueJson([
                'success' => true,
                'dominant_mood' => 'Aşk',
                'confidence' => 0.94,
                'description' => 'Derin edebi temalar ve duygusal katmanlar içeren şiirsel ifade.',
                'color_hex' => '#ef4444',
                'metrics' => [
                    'word_count' => 4,
                    'character_count' => 32,
                    'reading_time_minutes' => 0.1,
                ],
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $poetry = new \YakNet\Api\Poetry($client);

        // 1. Poems: listResource
        $poems = $poetry->poems->listResource();
        $this->assertInstanceOf(\YakNet\Api\Poetry\PoemListResponse::class, $poems);
        $this->assertTrue($poems->getSuccess());
        $this->assertSame(1, $poems->getCount());
        $poemList = $poems->getPoems();
        $this->assertNotNull($poemList);
        $this->assertSame('Ruhun Teninde Mühürlü Hürriyet', $poemList[0]->getTitle());

        // 2. Daily: get
        $daily = $poetry->daily->get();
        $this->assertInstanceOf(\YakNet\Api\Poetry\DailyContentResponse::class, $daily);
        $this->assertTrue($daily->getSuccess());
        $this->assertNotNull($daily->getVerseOfTheDay());
        $this->assertStringContainsString('Karanlık gecede', (string) $daily->getVerseOfTheDay()->getVerse());

        // 3. Dictionary: lookup
        $dict = $poetry->dictionary->lookup(['q' => 'vuslat']);
        $this->assertInstanceOf(\YakNet\Api\Poetry\DictionaryResponse::class, $dict);
        $this->assertTrue($dict->getSuccess());
        $this->assertTrue($dict->getFound());
        $this->assertSame('vuslat', $dict->getKelime());

        // 4. Sentiment: analyze
        $sentimentReq = new \YakNet\Api\Poetry\SentimentAnalyzeRequest([
            'text' => 'Gözlerin gözlerime değince felaketim olurdu ağlardım',
        ]);
        $analysis = $poetry->sentiment->analyze($sentimentReq);
        $this->assertInstanceOf(\YakNet\Api\Poetry\SentimentAnalyzeResponse::class, $analysis);
        $this->assertTrue($analysis->getSuccess());
        $this->assertSame('Aşk', $analysis->getDominantMood());
        $this->assertEquals(0.94, $analysis->getConfidence());
    }

    public function testTurkiyeService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'count' => 81,
                'provinces' => [
                    ['id' => 34, 'code' => '34', 'name' => 'İstanbul', 'slug' => 'istanbul', 'region' => 'Marmara'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'postal_code' => '34710',
                'province' => ['id' => 34, 'code' => '34', 'name' => 'İstanbul'],
                'district_count' => 39,
            ])
            ->queueJson([
                'success' => true,
                'valid' => true,
                'tckn' => '10000000146',
                'masked_tckn' => '10*******46',
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $turkiye = new \YakNet\Api\Turkiye($client);

        // 1. Provinces
        $provinces = $turkiye->provinces->listResource(['region' => 'Marmara']);
        $this->assertInstanceOf(\YakNet\Api\Turkiye\ProvinceListResponse::class, $provinces);
        $this->assertTrue($provinces->getSuccess());
        $this->assertCount(1, $provinces->getProvinces());
        $this->assertSame('İstanbul', $provinces->getProvinces()[0]->getName());

        // 2. Postal Code Lookup
        $postal = $turkiye->postalCodes->lookup(['code' => '34710']);
        $this->assertInstanceOf(\YakNet\Api\Turkiye\PostalCodeLookupResponse::class, $postal);
        $this->assertTrue($postal->getSuccess());
        $this->assertSame('34710', $postal->getPostalCode());

        // 3. TCKN Validate
        $tcknRes = $turkiye->identity->validateTckn(new \YakNet\Api\Turkiye\TcknValidateRequest([
            'tckn' => '10000000146',
        ]));
        $this->assertInstanceOf(\YakNet\Api\Turkiye\TcknValidateResponse::class, $tcknRes);
        $this->assertTrue($tcknRes->getValid());
        $this->assertSame('10*******46', $tcknRes->getMaskedTckn());
    }

    public function testAccessibilityService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'foreground' => '#000000',
                'background' => '#ffffff',
                'contrast_ratio' => 21.0,
                'formatted_ratio' => '21:1',
                'wcag_compliance' => [
                    'normal_text' => ['aa' => true, 'aaa' => true],
                ],
            ])
            ->queueJson([
                'success' => true,
                'original' => '#3b82f6',
                'simulations' => [
                    'protanopia' => ['name' => 'Protanopi', 'hex' => '#1d88f6'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'atesman_score' => 74.5,
                'difficulty_level' => 'Kolay',
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $a11y = new \YakNet\Api\Accessibility($client);

        // 1. Contrast Calculate
        $contrast = $a11y->contrast->calculate(new \YakNet\Api\Accessibility\ContrastCalculateRequest([
            'foreground' => '#000000',
            'background' => '#ffffff',
        ]));
        $this->assertInstanceOf(\YakNet\Api\Accessibility\ContrastCalculateResponse::class, $contrast);
        $this->assertTrue($contrast->getSuccess());
        $this->assertEquals(21.0, $contrast->getContrastRatio());

        // 2. Colorblind Simulate
        $sim = $a11y->colorblind->simulate(new \YakNet\Api\Accessibility\ColorblindSimulateRequest([
            'color' => '#3b82f6',
        ]));
        $this->assertInstanceOf(\YakNet\Api\Accessibility\ColorblindSimulateResponse::class, $sim);
        $this->assertTrue($sim->getSuccess());

        // 3. Readability Score
        $read = $a11y->readability->score(new \YakNet\Api\Accessibility\ReadabilityScoreRequest([
            'text' => 'Erişilebilirlik herkes içindir.',
        ]));
        $this->assertInstanceOf(\YakNet\Api\Accessibility\ReadabilityScoreResponse::class, $read);
        $this->assertTrue($read->getSuccess());
        $this->assertEquals(74.5, $read->getAtesmanScore());
    }

    public function testCdnJsService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'query' => 'vue',
                'count' => 1,
                'results' => [
                    ['name' => 'vue', 'version' => '3.5.13', 'description' => 'The Progressive JavaScript Framework'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'hashes' => [
                    'sha384' => 'sha384-mockhash123',
                ],
                'script_tag' => '<script src="https://cdnjs.yakhub.com.tr/vue.js" integrity="sha384-mockhash123" crossorigin="anonymous"></script>',
            ]);

        $client = new Client(['api_key' => 'yk_live_test_key'], $mock);
        $cdnjs = new \YakNet\Api\CdnJs($client);

        // 1. Libraries Search
        $search = $cdnjs->libraries->search(['q' => 'vue']);
        $this->assertInstanceOf(\YakNet\Api\CdnJs\LibrarySearchResponse::class, $search);
        $this->assertTrue($search->getSuccess());
        $this->assertSame('vue', $search->getResults()[0]->getName());

        // 2. SRI Generate
        $sri = $cdnjs->sri->generate(new \YakNet\Api\CdnJs\SriGenerateRequest([
            'content' => 'console.log("hello");',
        ]));
        $this->assertInstanceOf(\YakNet\Api\CdnJs\SriGenerateResponse::class, $sri);
        $this->assertTrue($sri->getSuccess());
        $this->assertStringContainsString('integrity="sha384-mockhash123"', $sri->getScriptTag());
    }

    public function testDiscoveryGeneratorRegeneratesCleanlyFromLocalSpecs(): void
    {
        $discoveryDir = dirname(__DIR__).DIRECTORY_SEPARATOR.'discovery';
        $tempOut = sys_get_temp_dir().DIRECTORY_SEPARATOR.'yaknet_sdk_gen_test_'.uniqid();

        $generator = new DiscoveryGenerator();
        $stats = $generator->generateFromDirectory($discoveryDir, $tempOut);

        $this->assertSame(81, $stats['services']);
        $this->assertGreaterThan(1060, $stats['files']);
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Storage.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Whois.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'SqlStudio.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'SearchStudio.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakSocial.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakSocial'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Timelines.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'PdfDocs.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CryptoHash.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'DataCleaner.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'GraphAnalytics.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'HttpSecurity.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CloudDns.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CloudKms.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Dlp.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Totp.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Yakopedia.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CloudArmor.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Authenticator.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakTube.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CloudFinance.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakHub.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Poetry.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Turkiye.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Accessibility.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CdnJs.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Turkiye'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Provinces.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Accessibility'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Contrast.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CdnJs'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Libraries.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Poetry'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Poems.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Poetry'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Sentiment.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakHub'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Repository.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakHub'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Admin.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'CloudFinance'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Rates.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'YakTube'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Videos.php');
        $this->assertFileExists($tempOut.DIRECTORY_SEPARATOR.'Storage'.DIRECTORY_SEPARATOR.'Resource'.DIRECTORY_SEPARATOR.'Objects.php');

        // Cleanup temporary directory
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tempOut, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($tempOut);
    }

    public function testDynLinkBinaryAndBootstrap(): void
    {
        $rootDir = dirname(__DIR__);
        $ydlPath = $rootDir . '/dist/api-client-services.ydl';
        $stubsPath = $rootDir . '/stubs/api-client-services.stub.php';
        $bootstrapPath = $rootDir . '/bootstrap.php';

        $this->assertFileExists($ydlPath, 'The compiled .ydl binary dynamic library must exist in dist/');
        $this->assertFileExists($stubsPath, 'The IDE autocomplete stubs must exist in stubs/');
        $this->assertFileExists($bootstrapPath, 'The universal bootstrap.php loader must exist');

        // Assert size of the .ydl binary is compact (extreme compression vs 850+ files)
        $ydlSize = filesize($ydlPath);
        $this->assertLessThan(900 * 1024, $ydlSize, 'Binary .ydl must be compact and under 900 KB');

        // If DynLink runtime is present, verify binary inspection
        if (class_exists(\YakNet\DynLink\DynLink::class)) {
            $inspected = \YakNet\DynLink\DynLink::inspect($ydlPath);
            $this->assertSame('yaknet/api-client-services', $inspected->manifest->name);
            $this->assertGreaterThan(1000, count($inspected->exportTable->all()));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Client'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Turkiye'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Accessibility'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\CdnJs'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Identifiers'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\JwtStudio'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\IpCalc'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\TurkishNlp'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Chemistry'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\Whois'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\SqlStudio'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\PaymentTools'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\X509Studio'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\TrCompliance'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\SearchStudio'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\YakSocial'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\PdfDocs'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\CryptoHash'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\DataCleaner'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\GraphAnalytics'));
            $this->assertTrue($inspected->exportTable->has('YakNet\Api\HttpSecurity'));
        }
    }

    public function testPlatformExpansionFourteenNewSdkServicesWorkAndHydrateModels(): void
    {
        $mock = (new MockTransport())
            ->queueJson(['success' => true, 'operation' => 'SELECT', 'is_read_only' => true, 'tables' => ['users'], 'formatted_sql' => "SELECT id\nFROM users"])
            ->queueJson(['success' => true, 'valid' => true, 'masked_pan' => '979205******0005', 'network' => 'Troy', 'is_troy' => true, 'turkish_issuer' => 'Türkiye İş Bankası'])
            ->queueJson(['success' => true, 'valid' => true, 'normalized' => '34 YK 2026', 'province_name' => 'İstanbul'])
            ->queueJson(['success' => true, 'query' => 'sirket', 'total_hits' => 1, 'returned_count' => 1, 'hits' => [['index' => 0, 'score' => 7.5, 'matched_fields' => ['title']]]]);

        $client = new Client(['api_key' => 'yk_live_75_services'], $mock);

        $sql = new \YakNet\Api\SqlStudio($client);
        $sqlRes = $sql->queries->format(new \YakNet\Api\SqlStudio\SqlFormatRequest(['sql' => 'select id from users']));
        $this->assertInstanceOf(\YakNet\Api\SqlStudio\SqlFormatResponse::class, $sqlRes);
        $this->assertTrue($sqlRes->getIsReadOnly());

        $pay = new \YakNet\Api\PaymentTools($client);
        $cardRes = $pay->cards->inspect(new \YakNet\Api\PaymentTools\CardInspectRequest(['card_number' => '9792050000000005']));
        $this->assertTrue($cardRes->getIsTroy());
        $this->assertSame('Türkiye İş Bankası', $cardRes->getTurkishIssuer());

        $trc = new \YakNet\Api\TrCompliance($client);
        $plate = $trc->compliance->parsePlate(new \YakNet\Api\TrCompliance\PlateParseRequest(['plate' => '34yk2026']));
        $this->assertSame('İstanbul', $plate->getProvinceName());

        $search = new \YakNet\Api\SearchStudio($client);
        $hits = $search->engine->query(new \YakNet\Api\SearchStudio\SearchQueryRequest(['query' => 'sirket']));
        $this->assertSame(1, $hits->getTotalHits());

        $remainingTen = [
            new \YakNet\Api\JsonSchema($client),
            new \YakNet\Api\EnvConfig($client),
            new \YakNet\Api\SitemapRobots($client),
            new \YakNet\Api\RateLimit($client),
            new \YakNet\Api\FeatureFlags($client),
            new \YakNet\Api\SshKeys($client),
            new \YakNet\Api\X509Studio($client),
            new \YakNet\Api\ImageStudio($client),
            new \YakNet\Api\Localization($client),
            new \YakNet\Api\MarkdownStudio($client),
        ];
        $this->assertCount(10, $remainingTen);
    }

    public function testWhoisService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'domain' => 'yakhub.com.tr',
                'punycode' => 'yakhub.com.tr',
                'tld' => 'com.tr',
                'is_tr_domain' => true,
                'registered' => true,
                'available' => false,
                'days_until_expiry' => 528,
                'domain_age_days' => 933,
                'parsed' => [
                    'created_date' => '2024-05-10',
                    'expiration_date' => '2028-05-10',
                    'registrar' => 'METUnic Bilişim A.Ş.',
                    'nameservers' => ['ns1.yakhub.com.tr', 'ns2.yakhub.com.tr'],
                ],
                'source' => 'whois.trabis.gov.tr',
                'protocol' => 'WHOIS/43',
            ])
            ->queueJson([
                'success' => true,
                'count' => 2,
                'available_count' => 1,
                'registered_count' => 1,
                'results' => [
                    ['domain' => 'yakhub.com.tr', 'registered' => true, 'available' => false, 'tld' => 'com.tr'],
                    ['domain' => 'bos-proje-2099.com.tr', 'registered' => false, 'available' => true, 'tld' => 'com.tr'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'count' => 1,
                'iana_fallback_server' => 'whois.iana.org',
                'servers' => [
                    ['tld' => 'com.tr', 'whois_server' => 'whois.trabis.gov.tr', 'port' => 43, 'is_trabis' => true, 'registry_type' => 'TRABIS (.tr)'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'input' => 'şirket.com.tr',
                'unicode_domain' => 'şirket.com.tr',
                'ascii_punycode' => 'xn--irket-idb.com.tr',
                'tld' => 'com.tr',
                'is_idn' => true,
                'is_tr_domain' => true,
            ]);

        $client = new Client(['api_key' => 'yk_live_whois_test'], $mock);
        $whois = new \YakNet\Api\Whois($client);

        $lookup = $whois->domains->lookup(new \YakNet\Api\Whois\WhoisLookupRequest(['domain' => 'yakhub.com.tr']));
        $this->assertInstanceOf(\YakNet\Api\Whois\WhoisLookupResponse::class, $lookup);
        $this->assertTrue($lookup->getRegistered());
        $this->assertTrue($lookup->getIsTrDomain());
        $this->assertSame('whois.trabis.gov.tr', $lookup->getSource());
        $this->assertSame('METUnic Bilişim A.Ş.', $lookup->getParsed()?->getRegistrar());

        $avail = $whois->domains->checkAvailability(new \YakNet\Api\Whois\BulkAvailabilityRequest([
            'domains' => ['yakhub.com.tr', 'bos-proje-2099.com.tr'],
        ]));
        $this->assertInstanceOf(\YakNet\Api\Whois\BulkAvailabilityResponse::class, $avail);
        $this->assertSame(1, $avail->getAvailableCount());

        $servers = $whois->tld->servers(['tld' => 'com.tr']);
        $this->assertInstanceOf(\YakNet\Api\Whois\WhoisServersResponse::class, $servers);
        $srvList = $servers->getServers();
        $this->assertNotNull($srvList);
        $this->assertSame('whois.trabis.gov.tr', $srvList[0]->getWhoisServer());

        $idn = $whois->idn->convert(new \YakNet\Api\Whois\IdnConvertRequest(['domain' => 'şirket.com.tr']));
        $this->assertInstanceOf(\YakNet\Api\Whois\IdnConvertResponse::class, $idn);
        $this->assertSame('xn--irket-idb.com.tr', $idn->getAsciiPunycode());
    }

    public function testMegaExpansionTwentyNineNewSdkServicesInstantiateAndHydrateTypedModels(): void
    {
        $mock = (new MockTransport())
            ->queueJson(['success' => true, 'version' => 'v7', 'count' => 1, 'uuid' => '01937000-0000-7000-8000-000000000001', 'uuids' => ['01937000-0000-7000-8000-000000000001']])
            ->queueJson(['success' => true, 'version' => 4, 'network_address' => '192.168.10.0', 'usable_hosts' => 254, 'scope' => 'PRIVATE_RFC1918'])
            ->queueJson(['success' => true, 'word' => 'Kitap', 'case' => 'dative', 'suffix' => 'a', 'result' => 'Kitaba'])
            ->queueJson(['success' => true, 'formula' => 'C6H12O6', 'molar_mass_g_mol' => 180.156, 'composition' => [['symbol' => 'C', 'name_tr' => 'Karbon', 'count' => 6, 'mass_percent' => 40.0]]])
            ->queueJson(['success' => true, 'gross_salary' => 65000.0, 'net_salary' => 51240.5, 'total_employer_cost' => 77837.5]);

        $client = new Client(['api_key' => 'yk_live_mega_sdk'], $mock);

        // Verify typed calls on representative new services
        $ids = new \YakNet\Api\Identifiers($client);
        $uuidRes = $ids->uuid->generate(['version' => 'v7']);
        $this->assertSame('01937000-0000-7000-8000-000000000001', $uuidRes->getUuid());

        $ipcalc = new \YakNet\Api\IpCalc($client);
        $sub = $ipcalc->cidr->subnet(new \YakNet\Api\IpCalc\SubnetRequest(['cidr' => '192.168.10.5/24']));
        $this->assertSame(254, $sub->getUsableHosts());

        $nlp = new \YakNet\Api\TurkishNlp($client);
        $inflected = $nlp->morphology->inflectSuffix(new \YakNet\Api\TurkishNlp\SuffixInflectRequest(['word' => 'Kitap', 'case' => 'dative']));
        $this->assertSame('Kitaba', $inflected->getResult());

        $chem = new \YakNet\Api\Chemistry($client);
        $mass = $chem->elements->molarMass(new \YakNet\Api\Chemistry\MolarMassRequest(['formula' => 'C6H12O6']));
        $this->assertEquals(180.156, $mass->getMolarMassGMol());
        $this->assertSame('Karbon', $mass->getComposition()[0]->getNameTr());

        $payroll = new \YakNet\Api\TrPayroll($client);
        $sal = $payroll->calculations->salary(new \YakNet\Api\TrPayroll\SalaryCalcRequest(['gross_salary' => 65000]));
        $this->assertEquals(51240.5, $sal->getNetSalary());

        // Instantiate all remaining 24 new services to verify 100% of 29 new services wire cleanly
        $allNewServices = [
            new \YakNet\Api\Encoding($client),
            new \YakNet\Api\JwtStudio($client),
            new \YakNet\Api\SemVer($client),
            new \YakNet\Api\RegexLab($client),
            new \YakNet\Api\DataTransform($client),
            new \YakNet\Api\DiffEngine($client),
            new \YakNet\Api\MockFactory($client),
            new \YakNet\Api\HttpInspector($client),
            new \YakNet\Api\MimeCatalog($client),
            new \YakNet\Api\MacLookup($client),
            new \YakNet\Api\CronBuilder($client),
            new \YakNet\Api\ColorStudio($client),
            new \YakNet\Api\BarcodeStudio($client),
            new \YakNet\Api\SvgCharts($client),
            new \YakNet\Api\IcsCalendar($client),
            new \YakNet\Api\VCardStudio($client),
            new \YakNet\Api\LoanCalc($client),
            new \YakNet\Api\EcommerceCalc($client),
            new \YakNet\Api\TrTelecom($client),
            new \YakNet\Api\IslamicCalendar($client),
            new \YakNet\Api\GeoSpatial($client),
            new \YakNet\Api\UnitConverter($client),
            new \YakNet\Api\MathStats($client),
            new \YakNet\Api\Astronomy($client),
        ];
        $this->assertCount(24, $allNewServices);
    }

    public function testYakSocialService(): void
    {
        $mock = (new MockTransport())
            ->queueJson([
                'success' => true,
                'title' => 'YakSocial',
                'version' => '2.0.0',
                'protocols' => ['activitypub', 'webfinger', 'nodeinfo-2.0', 'jsonfeed-1.1', 'rss-2.0'],
                'stats' => ['users_count' => 1, 'posts_count' => 2, 'articles_count' => 2],
            ])
            ->queueJson([
                'success' => true,
                'count' => 1,
                'posts' => [
                    [
                        'id' => 101,
                        'uri' => 'https://social.yakhub.com.tr/ap/note/101',
                        'content_text' => 'Merhaba YakNet Fediverse!',
                        'likes_count' => 3,
                        'author' => ['username' => 'YakNet', 'display_name' => 'Enes Yakıştır'],
                    ],
                ],
            ])
            ->queueJson([
                'success' => true,
                'post' => [
                    'id' => 102,
                    'uri' => 'https://social.yakhub.com.tr/ap/note/102',
                    'content_text' => 'SDK uzerinden yayinlandi #yaksocial',
                    'hashtags' => ['yaksocial'],
                ],
            ])
            ->queueJson([
                'success' => true,
                'account' => [
                    'id' => 1,
                    'username' => 'YakNet',
                    'acct' => 'YakNet@social.yakhub.com.tr',
                    'yaknet_linked' => true,
                ],
            ])
            ->queueJson([
                'subject' => 'acct:YakNet@social.yakhub.com.tr',
                'aliases' => ['https://social.yakhub.com.tr/ap/actor/YakNet'],
            ]);

        $client = new Client(['api_key' => 'yk_live_yaksocial_sdk'], $mock);
        $social = new \YakNet\Api\YakSocial($client);

        $instance = $social->instance->getInfo();
        $this->assertTrue($instance->getSuccess());
        $this->assertSame('YakSocial', $instance->getTitle());
        $this->assertSame('2.0.0', $instance->getVersion());
        $this->assertSame(2, $instance->getStats()->getPostsCount());

        $timeline = $social->timelines->getPublic(['limit' => 10]);
        $this->assertSame(1, $timeline->getCount());
        $this->assertSame('Merhaba YakNet Fediverse!', $timeline->getPosts()[0]->getContentText());

        $created = $social->posts->create(new \YakNet\Api\YakSocial\CreatePostRequest([
            'content' => 'SDK uzerinden yayinlandi #yaksocial',
        ]));
        $this->assertSame(102, $created->getPost()->getId());

        $me = $social->accounts->verifyCredentials();
        $this->assertSame('YakNet@social.yakhub.com.tr', $me->getAccount()->getAcct());
        $this->assertTrue($me->getAccount()->getYaknetLinked());

        $wf = $social->federation->webfinger(['resource' => 'acct:YakNet@social.yakhub.com.tr']);
        $this->assertIsArray($wf);
        $this->assertSame('acct:YakNet@social.yakhub.com.tr', $wf['subject']);
    }

    public function testFourNewEightyServiceMilestoneApis(): void
    {
        $mock = (new MockTransport())
            ->queueJson(['success' => true, 'invoice_number' => 'YK-2026-001', 'subtotal' => 1000, 'tax_total' => 200, 'grand_total' => 1200, 'print_ready' => true])
            ->queueJson(['success' => true, 'leaf_count' => 4, 'tree_depth' => 3, 'merkle_root' => 'abc123root', 'proof_verified' => true])
            ->queueJson(['success' => true, 'input_count' => 3, 'unique_count' => 2, 'removed_count' => 1])
            ->queueJson(['success' => true, 'reachable' => true, 'total_cost' => 5, 'hop_count' => 2, 'path' => ['A', 'B', 'D']])
            ->queueJson(['success' => true, 'header_name' => 'Content-Security-Policy', 'strict_level' => 'high', 'directives_count' => 9])
            ->queueJson(['success' => true, 'score' => 70, 'grade' => 'B', 'present_count' => 3]);

        $client = new Client(['api_key' => 'yk_live_80_services'], $mock);

        $pdfDocs = new \YakNet\Api\PdfDocs($client);
        $invoice = $pdfDocs->docs->invoice(new \YakNet\Api\PdfDocs\InvoiceGenerateRequest([
            'issuer_name' => 'YakNet',
            'customer_name' => 'Acme',
            'items' => [['description' => 'Cloud', 'quantity' => 1, 'unit_price' => 1000]],
        ]));
        $this->assertEquals(1200, $invoice->getGrandTotal());

        $crypto = new \YakNet\Api\CryptoHash($client);
        $merkle = $crypto->toolkit->merkle(new \YakNet\Api\CryptoHash\MerkleTreeRequest([
            'leaves' => ['a', 'b', 'c', 'd'],
            'proof_index' => 1,
        ]));
        $this->assertTrue($merkle->getProofVerified());
        $this->assertSame('abc123root', $merkle->getMerkleRoot());

        $cleaner = new \YakNet\Api\DataCleaner($client);
        $dedup = $cleaner->records->deduplicate(new \YakNet\Api\DataCleaner\DataDeduplicateRequest([
            'records' => [['city' => 'İstanbul'], ['city' => 'istanbul'], ['city' => 'İzmir']],
            'keys' => ['city'],
        ]));
        $this->assertSame(2, $dedup->getUniqueCount());

        $graph = new \YakNet\Api\GraphAnalytics($client);
        $path = $graph->algorithms->shortestPath(new \YakNet\Api\GraphAnalytics\ShortestPathRequest([
            'nodes' => ['A', 'B', 'D'],
            'edges' => [['from' => 'A', 'to' => 'B', 'weight' => 2], ['from' => 'B', 'to' => 'D', 'weight' => 3]],
            'source' => 'A',
            'target' => 'D',
        ]));
        $this->assertTrue($path->getReachable());
        $this->assertSame(['A', 'B', 'D'], $path->getPath());

        $httpSec = new \YakNet\Api\HttpSecurity($client);
        $csp = $httpSec->headers->buildCsp(new \YakNet\Api\HttpSecurity\CspBuildRequest(['preset' => 'strict']));
        $this->assertSame('Content-Security-Policy', $csp->getHeaderName());
        $this->assertSame('high', $csp->getStrictLevel());

        $audit = $httpSec->headers->auditHeaders(new \YakNet\Api\HttpSecurity\SecurityHeaderAuditRequest([
            'headers' => ['Strict-Transport-Security' => 'max-age=31536000'],
        ]));
        $this->assertSame(70, $audit->getScore());
        $this->assertSame('B', $audit->getGrade());
    }
}
