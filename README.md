# FFans IP Location

Local port for Flarum 1.8 · [License](LICENSE)

A [Flarum](http://flarum.org) extension. Compliant IP geolocation display for internet platforms serving Mainland China. For Mainland China, only provincial-level divisions are displayed; for other countries or regions, only the country or region name is displayed.

Locations are displayed on posts and user profiles. A user profile shows the publication location of the user's latest comment post visible to the current visitor, and this display can be disabled independently in the extension settings.

## Requirements

- Flarum 1.x starting with 1.8.19
- PHP 8.x starting with 8.2, with zlib enabled

## Installation

This workspace uses the `../extensions/*` path repository configured in `forum/composer.json`. Run these commands from the workspace root to build and enable the local source.

```sh
(cd extensions/ip-location/js && npm ci && npm run build)
cd forum
composer install
php flarum extension:enable ffans-ip-location
php flarum assets:publish
php flarum cache:clear
```

## Updating

After updating the local source, rebuild the frontend and run these commands from `forum`.

```sh
composer update ffans/ip-location
php flarum migrate
php flarum cache:clear
```

## Configure the offline location databases

The extension bundles gzip-compressed IPv4 and IPv6 XDB databases. After enabling the extension, click **Initialize databases** on its settings page. The backend installs the databases into the Flarum storage directory:

```text
storage/ffans-ip-location/ip2region_v4.xdb
storage/ffans-ip-location/ip2region_v6.xdb
```

IP addresses cannot be resolved until the databases are initialized, but posting is never blocked. You can also inspect or install the databases manually with these commands:

```bash
php flarum ffans-ip-location:database-status
php flarum ffans-ip-location:database-update
php flarum ffans-ip-location:backfill
```

- `database-status` checks the installation status of the geolocation databases.
- `database-update` extracts the geolocation databases. Database data is updated with extension releases.
- `backfill` resolves post IP locations again. By default, it processes only posts without IP location information.
  - Use `--force` to resolve all posts again.
  - This feature is also available on the extension settings page.

The default `sync` driver supports new posts and the `backfill` command. To start background tasks from the admin page, enable a Flarum 1.x asynchronous queue extension and run its worker as documented by the extension.

## Privacy policy

- The extension does not store IP addresses again; IP data comes from records maintained by Flarum Core.
- The extension never exposes raw IP addresses.
- It does not resolve or store cities, ISPs, coordinates, or ASN data.
- Editing a post does not change the location recorded when it was published.
- Lookup failures never prevent content from being published.

IP location is an estimate at the network level and may be affected by carrier routing, proxies, VPNs, and CGNAT. Site operators remain responsible for maintaining their own privacy policies, retention periods, and other compliance measures.

## Important Notes

This extension provides IP geolocation display functionality for internet platforms operating in Mainland China, to assist platform operators in showing IP‑derived location information within reasonable bounds. By default, it displays provincial‑level names for Mainland China IPs, and only country or region names for IPs from other countries or regions.

Whether to enable this extension is determined by the deploying platform operator based on their business context, operating territory, and applicable laws. Operators shall independently assess the suitability and compliance of display methods. This extension does not constitute legal advice, nor does it guarantee that enabling it alone will satisfy all compliance requirements.

This is a Flarum extension. It does not imply review, endorsement or approval of this extension’s features, display policies or regional naming by the Flarum Foundation.

IP geolocation resolution data comes from third‑party sources, which may contain location inaccuracies, update delays or variations in regional naming. The extension applies formatting processing to raw data according to its predefined display policy. Deploying operators shall perform verification and adjustments to fit their practical business needs.

## Translations

Want to help translate this extension? Visit [Robert Korulczyk's Weblate](https://weblate.rob006.net/projects/flarum2/ffans-ip-location/).

## Links

- [GitHub](https://github.com/ffans/ip-location)
- [Packagist](https://packagist.org/packages/ffans/ip-location)
- [Discuss in Chinese](https://discuss.flarum.org.cn/d/16551)

## Third-party code

This extension uses the official ip2region PHP XDB lookup code, along with IPv4 and IPv6 XDB database snapshots. These third‑party contents are licensed under Apache License 2.0 and are not covered by this project’s MIT license.

For detailed sources, versions, commit records, file paths and license information, please refer to [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

## License

Except for third‑party contents otherwise noted, the code of this project is released under the [MIT License](LICENSE).

This distribution also includes ip2region code and database files licensed under Apache License 2.0. Relevant copyright notices and full license texts can be found in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) and [lib/ip2region/LICENSE.md](lib/ip2region/LICENSE.md).
