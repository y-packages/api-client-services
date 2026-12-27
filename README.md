# YakNet API Client Services (`yaknet/api-client-services`)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/yaknet/api-client-services.svg?style=flat-square)](https://packagist.org/packages/yaknet/api-client-services)
[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE)
[![PHP Version Require](https://img.shields.io/packagist/php-v/yaknet/api-client-services.svg?style=flat-square)](https://packagist.org/packages/yaknet/api-client-services)

**YakNet Developer Console** (`https://developer-console.yakhub.com.tr`) üzerindeki tüm bulut servisleri için **Discovery JSON** şemalarından otomatik derlenen resmi, modüler ve yüksek performanslı PHP SDK kütüphanesi.

> **Not:** OAuth 2.0 / SSO kullanıcı girişi için `yaknet/y-auth`, Altcha PoW bot koruması ve WAF bileşenleri için `yaknet/yacaptcha` paketleri bağımsız olarak kullanılmaya devam eder. Bu paket tüm **YakNet Bulut / Konsol REST API** servislerini tek çatı altında sunar.

---

## Desteklenen Bulut Servisleri (81 Servis, 1.080 PHP Sınıfı, `src/` Altında 170 Öğe)

| Servis Sınıfı | Açıklama | Kaynaklar (Resources) |
| :--- | :--- | :--- |
| `YakNet\Api\Storage` | Cloud Storage kova (bucket) ve nesne depolama | `$storage->buckets`, `$storage->objects` |
| `YakNet\Api\Datastore` | Koleksiyon ve JSON belge tabanlı NoSQL veritabanı | `$datastore->collections`, `$datastore->documents` |
| `YakNet\Api\SecretManager` | AES-256 şifreli gizli anahtar kasası ve sürüm yönetimi | `$secrets->secrets`, `$secrets->versions` |
| `YakNet\Api\PubSub` | Asenkron konu (topic) yayıncılığı, Pull/Push kuyrukları ve ACK | `$pubsub->topics`, `$pubsub->subscriptions` |
| `YakNet\Api\CloudKv` | Düşük gecikmeli anahtar-değer deposu ve Remote Config | `$kv->entries` |
| `YakNet\Api\SmartLinks` | Akıllı kısa bağlantılar, dinamik QR kod ve tıklama analitiği | `$links->links`, `$links->qrcodes`, `$links->analytics` |
| `YakNet\Api\Monitoring` | HTTP/HTTPS Uptime izleyicileri, canlı yoklama ve SLA metrikleri | `$monitoring->uptimeChecks` |
| `YakNet\Api\CloudScheduler` | Yönetilen Cron HTTP görevleri ve anlık tetikleme | `$scheduler->jobs` |
| `YakNet\Api\Logging` | Merkezi denetim ve özel uygulama günlükleri okuma/yazma | `$logging->entries` |
| `YakNet\Api\CloudWebhooks` | Eventarc Webhook yönetimi, özel olay tetikleme ve imza doğrulama | `$webhooks->endpoints`, `$webhooks->events`, `$webhooks->deliveries` |
| `YakNet\Api\ResourceManager` | Proje meta verileri, kaynak kotaları ve servis etkinleştirme | `$rm->projects`, `$rm->services` |
| `YakNet\Api\CloudDns` | Yönetilen DNS bölgeleri, A/AAAA/CNAME/MX kayıt setleri, BIND ve yayılma testi | `$dns->zones`, `$dns->records`, `$dns->propagation` |
| `YakNet\Api\CloudKms` | Proje izoleli XChaCha20-Poly1305 AEAD şifreleme, HMAC imzalama ve CSPRNG | `$kms->cryptoKeys`, `$kms->random` |
| `YakNet\Api\Dlp` | Hassas veri keşfi (TCKN, TR IBAN, Kredi Kartı) ve KVKK maskeleme | `$dlp->content` |
| `YakNet\Api\CloudSecurity` | Harici WAF yük denetimi, SSRF/WebRisk URL kontrolü ve parola entropi testi | `$sec->threats`, `$sec->passwords` |
| `YakNet\Api\Totp` | RFC 6238 iki aşamalı doğrulama (2FA) kaydı, SVG QR ve TOTP kod doğrulama | `$totp->authenticator` |
| `YakNet\Api\DomainIntel` | Geçici e-posta ve MX doğrulaması, DNS sorgulama ve X.509 SSL denetimi | `$intel->email`, `$intel->dns`, `$intel->ssl` |
| `YakNet\Api\CloudMedia` | Vektörel SVG QR kodları, deterministik Identicon/Initials avatar ve rozetler | `$media->qr`, `$media->avatars`, `$media->badges` |
| `YakNet\Api\DeviceIntel` | User-Agent ve dil başlıklarından cihaz, işletim sistemi, tarayıcı ve bot tespiti | `$device->userAgent` |
| `YakNet\Api\TextUtils` | Türkçe metin/okuma süresi analizi, güvenli Markdown HTML, slug ve Link Unfurl | `$text->text`, `$text->web` |
| `YakNet\Api\CloudTime` | IANA zaman dilimi dönüştürücü, yaz saati (DST) ve Cron önizleme motoru | `$time->timezones`, `$time->cron` |
| `YakNet\Api\Yakopedia` | Yakopedia bilgi bankası Türkçe ansiklopedi arama, makale özeti ve rastgele madde | `$yakopedia->articles` |
| `YakNet\Api\CloudArmor` | Proof-of-Work (PoW) bot koruması challenge üretimi, jeton doğrulama ve WAF | `$armor->challenges`, `$armor->waf` |
| `YakNet\Api\Authenticator` | Mobil YakNet Authenticator gerçek zamanlı 2FA giriş onayı (Push Prompt) dağıtımı | `$auth->prompts` |
| `YakNet\Api\YakTube` | YakTube video platformu: Arama, HLS/MP4 akışları, kanal, oynatma listesi ve bulut arama geçmişi | `$yaktube->videos`, `$yaktube->channels`, `$yaktube->playlists`, `$yaktube->search`, `$yaktube->categories`, `$yaktube->instance`, `$yaktube->searchHistory` |
| `YakNet\Api\CloudFinance` | TCMB döviz kurları, para birimi dönüştürücü, TR/Uluslararası IBAN doğrulama, VKN ve KDV hesaplama | `$finance->rates`, `$finance->iban`, `$finance->tax`, `$finance->vkn` |
| `YakNet\Api\YakHub` | YakHub Git depoları, commitler, sürümler (releases), sorunlar (issues), organizasyonlar, admin ve DevOps | `$yakhub->repository`, `$yakhub->issue`, `$yakhub->organization`, `$yakhub->user`, `$yakhub->package`, `$yakhub->notification`, `$yakhub->settings`, `$yakhub->admin`, `$yakhub->miscellaneous` |
| `YakNet\Api\YakSocial` | YakSocial topluluk, blog/makale, etkileşim, arama ve ActivityPub / WebFinger / NodeInfo 2.0 / JSON Feed protokolleri | `$yaksocial->instance`, `$yaksocial->timelines`, `$yaksocial->posts`, `$yaksocial->articles`, `$yaksocial->accounts`, `$yaksocial->announcements`, `$yaksocial->gallery`, `$yaksocial->search`, `$yaksocial->federation` |
| `YakNet\Api\Poetry` | Enes Yakıştır Şiir Merkezi: Şiir arşivi, günün şiiri/beyti, rastgele mısra, edebi lügat, kafiye bulucu ve yapay zekâ duygu analizi | `$poetry->poems`, `$poetry->daily`, `$poetry->random`, `$poetry->dictionary`, `$poetry->rhyme`, `$poetry->sentiment` |
| `YakNet\Api\Turkiye` | Türkiye Açık Veri & Mülki İdare: 81 İl, 972 ilçe, posta kodları, plaka/alan kodları, resmi tatiller ve TCKN doğrulama | `$turkiye->provinces`, `$turkiye->districts`, `$turkiye->postalCodes`, `$turkiye->holidays`, `$turkiye->identity` |
| `YakNet\Api\Accessibility` | YakNet Accessibility & WCAG Studio: WCAG 2.1 renk kontrast oranı, renk körlüğü simülasyonu, HTML a11y ve okunabilirlik | `$a11y->contrast`, `$a11y->colorblind`, `$a11y->audit`, `$a11y->readability` |
| `YakNet\Api\CdnJs` | YakNet CdnJs / Açık Kaynak Kütüphane & SRI: NPM/Cdnjs paket arama, sürümler, SRI bütünlük karması ve HTML tag üretimi | `$cdnjs->libraries`, `$cdnjs->sri` |
| `YakNet\Api\Identifiers` | RFC 9562 UUID v1/v4/v5/v7, Crockford ULID, 64-bit Snowflake ID ve NanoID üretici/çözücü | `$ids->uuid`, `$ids->ulid`, `$ids->snowflake`, `$ids->nanoid` |
| `YakNet\Api\Encoding` | Çoklu taban kodlama (Base16/32/58/62/64/64URL), SHA-2/SHA-3/XXH128 karma, HMAC ve Mors alfabesi | `$encoding->base`, `$encoding->hashing`, `$encoding->morse` |
| `YakNet\Api\JwtStudio` | JWT başlık/yük çözümleme, `alg:none` zafiyet denetimi, HS256/384/512 imzalama ve doğrulama | `$jwt->tokens` |
| `YakNet\Api\SemVer` | SemVer 2.0.0 ayrıştırma, karşılaştırma, sürüm artırma ve `^`/`~`/`>=` kısıt çözümleyici | `$semver->versions` |
| `YakNet\Api\RegexLab` | ReDoS korumalı düzenli ifade testi, adlandırılmış grup yakalama, değiştirme ve desen kataloğu | `$regex->patterns` |
| `YakNet\Api\DataTransform` | JSON ↔ CSV, JSON → XML ve iç içe nesne düzleştirme/geri açma (`flatten`/`unflatten`) | `$transform->formats` |
| `YakNet\Api\DiffEngine` | LCS tabanlı satır satır Unified Diff ve yapısal JSON fark analizi | `$diff->compare` |
| `YakNet\Api\MockFactory` | Deterministik seed destekli sentetik Türk kişi (geçerli TCKN/IBAN), şirket (VKN) ve işlem üretici | `$mock->generators` |
| `YakNet\Api\IpCalc` | IPv4/IPv6 CIDR alt ağ analizi, netmask/wildcard, IP kapsama testi ve alt ağlara bölme | `$ipcalc->cidr` |
| `YakNet\Api\HttpInspector` | RFC HTTP durum kodları Türkçe rehberi ve OWASP güvenlik başlıkları puanlayıcı (A+..F) | `$http->statusCodes`, `$http->headers` |
| `YakNet\Api\MimeCatalog` | MIME türü sorgulama ve ikili Sihirli Bayt (Magic Bytes) ile uzantı sahteciliği (spoofing) tespiti | `$mime->types` |
| `YakNet\Api\MacLookup` | IEEE OUI donanım üreticisi sorgulama, Cisco/IEEE biçimlendirme, IPv6 EUI-64 ve LAA MAC üretimi | `$mac->addresses` |
| `YakNet\Api\CronBuilder` | Cron ifadelerini akıcı Türkçe cümleye çevirme ve parametrik Cron oluşturucu | `$cron->expressions` |
| `YakNet\Api\ColorStudio` | HEX/RGB/HSL/HSV/CMYK/LAB renk uzayı dönüşümü, renk uyumu ve 50–950 tasarım skalası | `$colors->spaces`, `$colors->palettes` |
| `YakNet\Api\BarcodeStudio` | GS1 EAN-13/8/UPC-A kontrol basamağı & ülke tespiti (868-869 TR) ve vektörel EAN-13/Code-128 SVG | `$barcodes->barcodes` |
| `YakNet\Api\SvgCharts` | Sunucu taraflı JavaScript'siz vektörel Sparkline, Sütun ve Halka (Donut) SVG grafik üretici | `$charts->render` |
| `YakNet\Api\IcsCalendar` | RFC 5545 alarmlı `.ics` takvim dosyası ve Google/Outlook etkinlik ekleme bağlantısı üretici | `$ics->events` |
| `YakNet\Api\VCardStudio` | vCard 3.0 dijital kartvizit (`.vcf`) ve Wi-Fi otomatik bağlanma QR kodu üretici | `$vcard->cards` |
| `YakNet\Api\LoanCalc` | KKDF ve BSMV dahil tüketici/konut/ticari kredi amortisman tablosu ve mevduat net getiri hesabı | `$loans->credit` |
| `YakNet\Api\TrPayroll` | Türkiye SGK/vergi dilimli Brüt/Net maaş bordrosu, kıdem/ihbar tazminatı ve Serbest Meslek Makbuzu | `$payroll->calculations` |
| `YakNet\Api\EcommerceCalc` | Pazaryeri komisyon/KDV kâr marjı, kargo desi hesabı ve fatura tutarını Türkçe yazıya çevirme | `$ecommerce->pricing` |
| `YakNet\Api\TrTelecom` | Türk telefon numaralarını E.164 biçimlendirme, operatör/alan kodu tespiti ve acil kısa numaralar | `$telecom->numbers` |
| `YakNet\Api\IslamicCalendar` | Miladi ↔ Hicri takvim dönüşümü, yıllık kandil/bayram takvimi ve astronomik namaz vakitleri | `$islamic->hijri`, `$islamic->prayer` |
| `YakNet\Api\GeoSpatial` | Haversine mesafe, pusula açısı, Türkiye iller arası mesafe/sürüş süresi ve sınırlayıcı kutu | `$geo->distance` |
| `YakNet\Api\UnitConverter` | Uzunluk, kütle, sıcaklık, dijital veri (GB vs GiB), hız ve basınç birimleri dönüştürücü | `$units->units` |
| `YakNet\Api\MathStats` | Standart sapma, çeyreklik (IQR), aykırı değer, doğrusal regresyon, asal çarpanlar ve Roma rakamı | `$math->statistics`, `$math->numbers` |
| `YakNet\Api\Astronomy` | Koordinat bazlı gün doğumu/batımı, alacakaranlık, sinodik Ay evresi ve mevsim dönümleri | `$astronomy->celestial` |
| `YakNet\Api\TurkishNlp` | TDK Türkçe heceleme, büyük/küçük ünlü uyumu, ses olaylı çekim eki ekleme ve ASCII düzeltici | `$nlp->morphology` |
| `YakNet\Api\Chemistry` | Periyodik tablo element bilgi bankası ve kimyasal formülden (`C6H12O6`) molekül kütlesi hesabı | `$chem->elements` |
| `YakNet\Api\Whois` | TRABIS (`.tr`) ve 100+ küresel uzantı için canlı WHOIS sorgulama, toplu müsaitlik kontrolü, sunucu rehberi ve IDN Punycode | `$whois->domains`, `$whois->tld`, `$whois->idn` |
| `YakNet\Api\SqlStudio` | SQL biçimlendirme, güvenlik/performans denetimi ve parametreli SELECT sorgu oluşturucu | `$sql->queries` |
| `YakNet\Api\JsonSchema` | Draft 2020-12 JSON Schema doğrulama, örnek veriden şema çıkarımı ve örnek veri üretimi | `$jsonschema->schemas` |
| `YakNet\Api\EnvConfig` | `.env` ayrıştırma, gizli anahtar maskeleme, `.env.example` fark analizi ve oluşturucu | `$env->files` |
| `YakNet\Api\SitemapRobots` | XML Sitemap oluşturma, `robots.txt` bot kural simülatörü ve HTML SEO denetleyicisi | `$seocrawl->crawler` |
| `YakNet\Api\RateLimit` | Proje izoleli atomik hız sınırlama (`consume`, `status`, `reset`) ve HTTP başlık üreticisi | `$ratelimit->buckets` |
| `YakNet\Api\FeatureFlags` | SHA-256 yüzdelik açılım, kural hedefleme ve A/B testi Z-testi anlamlılık hesaplayıcısı | `$flags->flags` |
| `YakNet\Api\PaymentTools` | Maskeli Luhn/BIN & Troy banka tespiti ve EMVCo TCMB TR Karekod (FAST) üretici/çözücü | `$payments->cards`, `$payments->trQr` |
| `YakNet\Api\SshKeys` | OpenSSH parmak izi/güç denetimi, Ed25519/RSA2048 anahtar çifti ve `authorized_keys` | `$ssh->keys` |
| `YakNet\Api\X509Studio` | PEM X.509 SSL sertifika çözücü, self-signed sertifika ve PKCS#10 CSR üreticisi | `$x509->certificates` |
| `YakNet\Api\TrCompliance` | Türkiye araç plaka analizi, YKN/MERSİS/KEP/Pasaport doğrulama ve 6698 KVKK denetimi | `$trcompliance->compliance` |
| `YakNet\Api\ImageStudio` | Özelleştirilebilir SVG yer tutucular ve 1200x630 OpenGraph paylaşım kartı üreticisi | `$imagestudio->svg` |
| `YakNet\Api\Localization` | Çok dilli i18n çeviri kapsaması, değişken tutarlılığı denetimi ve noktalı sözlük düzleştirici | `$localization->translations` |
| `YakNet\Api\MarkdownStudio` | YAML Frontmatter ayıklama, Türkçe slug TOC ağacı üretimi ve bağlantı güvenlik denetimi | `$markdownstudio->documents` |
| `YakNet\Api\SearchStudio` | Türkçe katlamalı tam metin arama, Levenshtein yazım hatası toleransı ve öneri motoru | `$searchstudio->engine` |
| `YakNet\Api\PdfDocs` | TR KDV/tevkifat hesaplı A4 fatura HTML, doğrulama kodlu makbuz ve vektörel SVG sertifika motoru | `$pdfdocs->docs` |
| `YakNet\Api\CryptoHash` | Argon2id/Bcrypt/PBKDF2/BLAKE2b özetleme, webhook HMAC imzalama ve SHA-256 Merkle Tree kanıt motoru | `$cryptohash->toolkit` |
| `YakNet\Api\DataCleaner` | JSON/CSV sütun profilleme, Türkçe katlamalı tekilleştirme (dedup) ve KVKK PII maskeleme | `$datacleaner->records` |
| `YakNet\Api\GraphAnalytics` | Ağırlıklı ağlarda Dijkstra en kısa yol, Kahn DAG topolojik sıralama/döngü tespiti ve merkezilik | `$graph->algorithms` |
| `YakNet\Api\HttpSecurity` | Content-Security-Policy (CSP) oluşturucu (Nginx/Apache kuralları) ve HTTP güvenlik başlığı puanlayıcı | `$httpsec->headers` |

---

## Kurulum

### Standart Kurulum (Önerilen — Tek İkili Dosya, 0 Disk Yükü)
Composer varsayılan olarak 1.080 kaynak dosyasını tek tek kopyalamak yerine, **YakNet DynLink** tarafından derlenmiş tek bir ikili kütüphaneyi (`dist/api-client-services.ydl` ~513 KB) ve IDE stubs tanımlarını indirir:

```bash
composer require yaknet/api-client-services
```

### Ham Kaynak Kod Kurulumu (Geliştirici Modu)
Eğer ham PHP kaynak kodlarını (`src/` altındaki 170 ana öğeyi / 1.080 dosyayı) doğrudan diskinize indirmek isterseniz `--prefer-source` parametresini kullanabilirsiniz:

```bash
composer require yaknet/api-client-services --prefer-source
```

---

## ⚡ DynLink (.ydl) İkili Kütüphane Mimarisi

Bu SDK, **Google API Client Services** gibi kütüphanelerin binlerce küçük PHP dosyasından dolayı neden olduğu disk darboğazını (özellikle Windows NTFS ve yavaş HDD disklerdeki kopyalama gecikmelerini) çözmek amacıyla **YakNet DynLink** motoru ile donatılmıştır:

1. **Ultra Hızlı Dağıtım:** 1.080 dosya yerine diskte sadece 1 adet sıkıştırılmış `.ydl` ikilisi (~513 KB) bulunur.
2. **Sıfır Disk I/O & Bellek Akışı:** `bootstrap.php` başlatıcısı ile sınıflar doğrudan bellek sanal dosya sistemi (`ydl://`) üzerinden talep anında (on-demand) yüklenir.
3. **Eksiksiz IDE Desteği:** `stubs/api-client-services.stub.php` sayesinde PhpStorm, VS Code (Intelephense) ve PHPStan kod tamamlama ve tip güvenliğinden %100 faydalanır.
4. **Yeniden Derleme:** Kaynak kodda değişiklik yapıldığında tek komutla ikili dosya güncellenir:
   ```bash
   composer build:ydl
   ```

---

## Hızlı Başlangıç

### 1. İstemci (Client) Kimlik Doğrulaması

YakNet Developer Console → **API'ler ve Servisler** ekranından aldığınız Proje API Anahtarını (`yk_live_...`) veya OAuth 2.0 `Client ID` / `Client Secret` bilgilerinizi tanımlayın:

```php
use YakNet\Api\Client;

$client = new Client();
$client->setApplicationName('BenimUygulamam');
$client->setApiKey('yk_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx');

// Alternatif: OAuth 2.0 İstemci Kimliği & Gizli Anahtarı ile:
// $client->setClientCredentials('CLIENT_ID', 'CLIENT_SECRET');
```

### 2. Cloud Storage Kullanımı

```php
use YakNet\Api\Storage;
use YakNet\Api\Storage\CreateBucketRequest;
use YakNet\Api\Storage\PutObjectRequest;

$storage = new Storage($client);

// Yeni kova oluşturma
$storage->buckets->insert(new CreateBucketRequest([
    'name' => 'faturalar-2026',
    'location' => 'tr-istanbul1',
    'storage_class' => 'STANDARD',
]));

// Nesne yükleme
$storage->objects->insert('faturalar-2026', new PutObjectRequest([
    'key' => 'kasim/fatura-1042.json',
    'content' => json_encode(['tutar' => 1450.00, 'para_birimi' => 'TRY']),
    'mime_type' => 'application/json',
]));

// Kovaları listeleme (Collection doğrudan foreach ile dönülebilir)
foreach ($storage->buckets->listBuckets() as $bucket) {
    echo $bucket->getUri() . ' (' . $bucket->getObjectsCount() . " nesne)\n";
}
```

### 3. Secret Manager Kullanımı

```php
use YakNet\Api\SecretManager;

$secrets = new SecretManager($client);
$version = $secrets->secrets->access('PAYMENT_API_SECRET');

$apiSecret = $version->getPayload();
```

### 4. Cloud Datastore (NoSQL) Kullanımı

```php
use YakNet\Api\Datastore;
use YakNet\Api\Datastore\UpsertDocumentRequest;

$datastore = new Datastore($client);

$datastore->documents->upsert('kullanicilar', 'usr_1001', new UpsertDocumentRequest([
    'data' => [
        'ad' => 'Ayşe Yılmaz',
        'paket' => 'kurumsal',
        'aktif' => true,
    ],
]));

$belge = $datastore->documents->get('kullanicilar', 'usr_1001');
print_r($belge->getData());
```

### 5. Cloud Pub/Sub & Cloud Logging

```php
use YakNet\Api\Logging;
use YakNet\Api\Logging\WriteLogEntryRequest;
use YakNet\Api\PubSub;
use YakNet\Api\PubSub\PublishMessageRequest;

$pubsub = new PubSub($client);
$pubsub->topics->publish('siparis.olustu', new PublishMessageRequest([
    'message' => ['siparis_no' => 'YN-9081'],
    'attributes' => ['kaynak' => 'web'],
]));

$logging = new Logging($client);
$logging->entries->write(new WriteLogEntryRequest([
    'action' => 'checkout.completed',
    'severity' => 'INFO',
    'summary' => 'Sipariş #YN-9081 tamamlandı',
    'details' => ['tutar' => 2400],
]));
```

### 6. Cloud KMS, Cloud DLP & Cloud TOTP (Yardımcı Mikroservisler)

```php
use YakNet\Api\CloudKms;
use YakNet\Api\CloudKms\EncryptRequest;
use YakNet\Api\Dlp;
use YakNet\Api\Dlp\DeidentifyContentRequest;
use YakNet\Api\Totp;
use YakNet\Api\Totp\TotpEnrollRequest;

// Proje izoleli XChaCha20-Poly1305 zarf şifreleme
$kms = new CloudKms($client);
$enc = $kms->cryptoKeys->encrypt('odeme-anahtari', new EncryptRequest([
    'plaintext' => 'TR330006100519786457841326',
]));
$ciphertext = $enc->getCiphertext(); // ykms:v1:...

// KVKK hassas veri maskeleme (TCKN, IBAN, Kredi Kartı, E-Posta)
$dlp = new Dlp($client);
$masked = $dlp->content->deidentify(new DeidentifyContentRequest([
    'text' => 'Müşteri TCKN: 10000000146, E-posta: ayse@yakhub.com.tr',
    'strategy' => 'mask',
]));
echo $masked->getTransformedText();

// RFC 6238 İki Aşamalı Doğrulama (2FA) kaydı ve SVG QR üretimi
$totp = new Totp($client);
$enroll = $totp->authenticator->enroll(new TotpEnrollRequest([
    'account_name' => 'ayse@yakhub.com.tr',
    'issuer' => 'YakDocs',
]));
$qrDataUri = $enroll->getQrDataUri();

// YakTube Video Platformu: Video Arama ve HLS Akışı Alma
$yaktube = new \YakNet\Api\YakTube($client);
$videos = $yaktube->search->videos(['search' => 'Yapay Zeka', 'count' => 5]);
foreach ($videos->getData() as $video) {
    echo $video->getName() . ' (Süre: ' . $video->getDuration() . " sn)\n";
}

// Cloud Finance: TCMB Döviz Kurları ve TR IBAN Doğrulama
$finance = new \YakNet\Api\CloudFinance($client);
$rates = $finance->rates->latest();
echo "USD/TRY: " . $rates->getRates()['USD']['selling'] . "\n";

$ibanCheck = $finance->iban->validate(new \YakNet\Api\CloudFinance\IbanValidateRequest([
    'iban' => 'TR88 0006 2005 1112 2233 3444 55',
]));
echo "Banka: " . $ibanCheck->getBankName() . " - Geçerli: " . ($ibanCheck->getValid() ? 'EVET' : 'HAYIR') . "\n";
```

### 7. YakHub Git Forge & DevOps Platformu Kullanımı

```php
use YakNet\Api\YakHub;

$yakhub = new YakHub($client);

// 1. Depo arama
$searchResults = $yakhub->repository->repoSearch(['q' => 'yaknet']);
foreach ($searchResults->getData() ?? [] as $repo) {
    echo "Depo: {$repo->getFullName()} ({$repo->getStarsCount()} yıldız) - {$repo->getHtmlUrl()}\n";
}

// 2. Depo detaylarını çekme
$repo = $yakhub->repository->repoGet('yaknet', 'api-client-services');
echo "Klonlama URL'i: {$repo->getCloneUrl()}\n";

// 3. YakHub sunucu versiyonunu ve canlı sistem telemetrisini sorgulama
$version = $yakhub->miscellaneous->getVersion();
echo "YakHub Motor Sürümü: " . $version->getVersion() . "\n";

$telemetry = $yakhub->miscellaneous->getYakHubStatus();
echo "Çalışma Süresi: " . $telemetry->getPlatform()?->getUptime() . " | PerfGuard: " . $telemetry->getPerfGuard()?->getStatus() . "\n";

// 4. Depo Kod İçgörüleri, Sürüm Notları ve Güvenlik Taraması (Secret Scan & Dependency Audit)
$insights = $yakhub->repository->repoGetYakHubInsights('yaknet', 'api-client-services');
echo "Toplam Kod Satırı: " . $insights->getCodeMetrics()?->getCodeLines() . " | Sağlık Puanı: " . $insights->getHealth()?->getScore() . "\n";

$scan = $yakhub->repository->repoGetYakHubSecurityScan('yaknet', 'api-client-services');
echo "Taranan Dosya: " . $scan->getFilesScanned() . "\n";
```

### 8. Enes Yakıştır Şiir Merkezi API Kullanımı

```php
use YakNet\Api\Poetry;
use YakNet\Api\Poetry\SentimentAnalyzeRequest;

$poetry = new Poetry($client);

// 1. Günün Şiiri ve Günün Beytini alma
$daily = $poetry->daily->get();
if ($daily->getSuccess()) {
    $votd = $daily->getVerseOfTheDay();
    echo "Günün Beyti: " . $votd->getVerse() . " (Şiir: " . $votd->getPoemTitle() . ")\n";
}

// 2. Edebi lügatte arama yapma
$dict = $poetry->dictionary->lookup(['q' => 'vuslat']);
if ($dict->getFound()) {
    echo "Kelime: {$dict->getKelime()} ({$dict->getKoken()})\n";
    foreach ($dict->getAnlamlar() ?? [] as $anlam) {
        echo "- {$anlam->getAnlam()}\n";
    }
}

// 3. Yapay Zekâ Şiir Duygu Analizi (ML)
$sentiment = $poetry->sentiment->analyze(new SentimentAnalyzeRequest([
    'text' => 'Gözlerin gözlerime değince felaketim olurdu ağlardım',
]));
echo "Baskın Duygu: " . $sentiment->getDominantMood() . " (Güven: %" . ($sentiment->getConfidence() * 100) . ")\n";
echo "Açıklama: " . $sentiment->getDescription() . "\n";
```

### 9. Türkiye Açık Veri & Mülki İdare Kullanımı

```php
use YakNet\Api\Turkiye;
use YakNet\Api\Turkiye\TcknValidateRequest;

$turkiye = new Turkiye($client);

// 1. Posta kodundan il ve ilçe tespiti
$postal = $turkiye->postalCodes->lookup(['code' => '34710']);
echo "İl: " . $postal->getProvince()->getName() . " (" . $postal->getProvince()->getCode() . ")\n";

// 2. 11 haneli TCKN matematiksel algoritma kontrolü
$tckn = $turkiye->identity->validateTckn(new TcknValidateRequest([
    'tckn' => '10000000146',
]));
echo "Geçerli: " . ($tckn->getValid() ? 'EVET' : 'HAYIR') . "\n";

// 3. Resmi tatil ve bayram takvimi
$holidays = $turkiye->holidays->listResource(['year' => 2026]);
foreach ($holidays->getHolidays() ?? [] as $h) {
    echo $h->getDate() . ' - ' . $h->getName() . ' (' . $h->getDays() . " gün)\n";
}
```

### 10. Accessibility & WCAG Studio Kullanımı

```php
use YakNet\Api\Accessibility;
use YakNet\Api\Accessibility\ContrastCalculateRequest;
use YakNet\Api\Accessibility\ReadabilityScoreRequest;

$a11y = new Accessibility($client);

// 1. WCAG 2.1 Renk Kontrastı Hesaplama
$contrast = $a11y->contrast->calculate(new ContrastCalculateRequest([
    'foreground' => '#1e293b',
    'background' => '#ffffff',
]));
echo "Kontrast Oranı: " . $contrast->getFormattedRatio() . "\n";
echo "Değerlendirme: " . $contrast->getEvaluation() . "\n";

// 2. Türkçe Ateşman Okunabilirlik Analizi
$read = $a11y->readability->score(new ReadabilityScoreRequest([
    'text' => 'Erişilebilir yazılımlar herkes için daha iyi bir dünya sunar.',
]));
echo "Ateşman Skoru: " . $read->getAtesmanScore() . " - Seviye: " . $read->getDifficultyLevel() . "\n";
```

### 11. CdnJs / Açık Kaynak Paket & SRI Kullanımı

```php
use YakNet\Api\CdnJs;
use YakNet\Api\CdnJs\SriGenerateRequest;

$cdnjs = new CdnJs($client);

// 1. Kütüphane Arama
$libs = $cdnjs->libraries->search(['q' => 'vue']);
foreach ($libs->getResults() ?? [] as $lib) {
    echo "Paket: " . $lib->getName() . " (v" . $lib->getVersion() . ")\n";
}

// 2. Subresource Integrity (SRI) Hash & Tag Üretimi
$sri = $cdnjs->sri->generate(new SriGenerateRequest([
    'content' => 'console.log("YakNet CDN");',
    'url' => 'https://cdnjs.yakhub.com.tr/ajax/libs/vue/3.5.13/vue.global.prod.js',
]));
echo "SRI Tag: " . $sri->getScriptTag() . "\n";
```

### 12. Gelen Webhook İmzalarını Doğrulama (`X-YakNet-Signature`)

```php
use YakNet\Api\Webhook\SignatureVerifier;

$rawBody = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_X_YAKNET_SIGNATURE'] ?? '';

if (!SignatureVerifier::verify($rawBody, $signature, 'whsec_gizli_imza_anahtariniz')) {
    http_response_code(401);
    exit('Geçersiz imza');
}
```

---

## Otomatik Kod Üretimi (Discovery Generator)

Konsola yeni bir API servisi veya metot eklendiğinde tüm `Service`, `Resource`, `Model` ve `Collection` sınıflarını otomatik üretmek için:

```bash
# Yerel discovery/*.json şemalarından üretir:
composer generate

# Doğrudan canlı YakNet Developer Console Discovery API'sinden şemaları çekip üretir:
php bin/generate-services --url=https://developer-console.yakhub.com.tr/api/discovery/v1/apis
```

---

## Test ve Statik Analiz

```bash
composer test
composer analyze
```

## Lisans

**YakNet Bilişim** tarafından geliştirilmiştir ve **MIT Lisansı** ile lisanslanmıştır.
