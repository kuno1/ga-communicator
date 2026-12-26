# Google Analytics Communicator

Tags: google-analytics, api  
Contributors: tarosky, Takahashi_Fumiki  
Tested up to: 7.2  
Requires at least: 6.5  
Requires PHP: 8.1  
Stable Tag: nightly  
License: GPLv3 or later  
License URI: http://www.gnu.org/licenses/gpl-3.0.txt

Let your WordPress communicate with Google Analytics API.

## Description

This plugin has custom functions to connect with Google Analytics.

**NOTICE:** [Google will stop Universal Analytics(UA) at July 1st, 2023](https://support.google.com/analytics/answer/11583528). Since then, you will be able to create only Google Analytics 4(GA4) accounts. API for UA is [Core Reporting API](https://developers.google.com/analytics/devguides/reporting/core/v4?hl=ja), and one for GA4 is [Google Analytics Data API](https://developers.google.com/analytics/devguides/reporting/data/v1). This API change is a breaking change. Please see [our wiki](https://github.com/kuno1/ga-communicator/wiki/MIgrate-to-Google-Analytics-Data-API-for-GA4) to check what you should do for the migration.

### Default Feature

- Setting screen. You can check the connection and set up GA tags.
- Popular posts widget.

### Register Service Account and Setup

To communicate with Google Analytics, WordPress needs permission to do so.

Service Account works as permission.

Get the service account key at Google API Console([document](https://developers.google.com/analytics/devguides/reporting/core/v4/quickstart/service-php?hl=ja)).

A service account is like a bot with email and performs like a virtual Google account.

1. Create a service account. You may be requested to create a new project, or else you can also use an existing project. The bot belongs to the project.
2. Get **private key** in JSON format for the service account.
3. Enable **Analytics Reporting API** and **Google Analytics API** for the project.
4. Copy the service account's email address and add it to a member of your Google Analytics account, properties, or profiles. It depends on your Google Analytics permission policy.
5. Go to your WordPress admin **Setting > Google Analytics Setting** and save the private key that you get in step 2.  

**NOTICE:** Save whole credentials including empty line with <kbd>⌘</kbd>+<kbd>A</kbd> and <kbd>⌘</kbd>+<kbd>C</kbd>. Otherwise, your key will be considered invalid by Google's API.

If the service account is valid, you can see your Google Analytics Properties in your WordPress Admin screen.

### Custom Use

If the setup is ready, you can communicate with Google Analytics through the function `ga_communicator_get_report( $config )`. It's a utility function to access [batchGet API](https://developers.google.com/analytics/devguides/reporting/core/v4/rest/v4/reports/batchGet).

For GA4, use `ga_communicator_get_report_ga4( $request )`. If you need 2 or more reports in a page, get them at once with `ga_communicator_get_reports_ga4( $requests )`. It's much faster than getting them one by one.

```php
$reports = ga_communicator_get_reports_ga4( [
	'pages'   => [ 'limit' => 5 ],
	'devices' => [
		'dimensions' => [ [ 'name' => 'deviceCategory' ] ],
	],
], function ( $row ) {
	return [ $row['dimensionValues'][0]['value'], $row['metricValues'][0]['value'] ];
} );
if ( ! is_wp_error( $reports ) ) {
	// $reports['pages'] and $reports['devices'] are available.
}
```

**NOTICE:** Functions prefixed with `ga_communicator_` are available only if this is installed as a plugin. If you use this as a Composer library, call the methods instead, e.g. `\Kunoichi\GaCommunicator::get_instance()->ga4_batch_get_reports( $requests )`.

Please visit our [Wiki](https://github.com/kuno1/ga-communicator/wiki) to find many code examples.

## Installation

This plugin is not hosted on WordPress.org. Choose one of the following depending on how you use it.

### As a Plugin

Download `ga-communicator.zip` from [GitHub Releases](https://github.com/kuno1/ga-communicator/releases) and upload it from **Plugins > Add New**, or install it with WP-CLI:

```
wp plugin install https://github.com/kuno1/ga-communicator/releases/latest/download/ga-communicator.zip --activate
```

The release zip is self-contained (dependencies are bundled and prefixed with PHP-Scoper).

If you manage plugins with Composer (e.g. alongside wpackagist), define the release zip as a `package` repository. Update `version` and `url` when you upgrade.

```json
{
	"repositories": [
		{
			"type": "package",
			"package": {
				"name": "kunoichi/ga-communicator-plugin",
				"version": "3.8.0",
				"type": "wordpress-plugin",
				"dist": {
					"type": "zip",
					"url": "https://github.com/kuno1/ga-communicator/releases/download/3.8.0/ga-communicator.zip"
				}
			}
		}
	],
	"require": {
		"kunoichi/ga-communicator-plugin": "3.8.0"
	},
	"extra": {
		"installer-paths": {
			"wp-content/plugins/ga-communicator/": [ "kunoichi/ga-communicator-plugin" ],
			"wp-content/plugins/{$name}/": [ "type:wordpress-plugin" ]
		}
	}
}
```

With `composer/installers`, the first matching rule in `installer-paths` wins. The package-name rule keeps the directory name `ga-communicator`, which matches the plugin path WordPress records on activation.

### Bundled in a Theme or Plugin (Composer Library)

```
composer require kunoichi/ga-communicator
```

The package is installed into `vendor/kunoichi/ga-communicator` as a library. The plugin main file `ga-communicator.php` is not included, so initialize it yourself:

```php
if ( class_exists( 'Kunoichi\GaCommunicator' ) ) {
	\Kunoichi\GaCommunicator::get_instance();
}
```

See our [Wiki](https://github.com/kuno1/ga-communicator/wiki/Install-via-Composer) for details.

## FAQ

### Where can I get support?

Please create a new ticket on the support forum.

### How can I contribute?

Create a new [issue](https://github.com/kuno1/ga-communicator/issues) or send [pull requests](https://github.com/kuno1/ga-communicator/pulls).

## Changelog

### 3.8.0

* **Requires PHP 8.1 and WordPress 6.5 or later.** Please check your environment before updating.
* Add `ga_communicator_get_reports_ga4()` to get multiple GA4 reports at once. It's much faster than getting them one by one.
* Stop requesting an access token on every API call.
* Fix fatal error on API failure. `WP_Error` is always returned.
* Add timeout to API requests: 30 seconds in total and 5 seconds for connection. You can change it with the filter `ga_communicator_api_timeout`. The latter requires the cURL extension.
* Fix conflict with other plugins which contain the same libraries, e.g. Guzzle.
* Update Guzzle to fix security issues.

### 3.7.1

* Fix setting error on individual activation under network install.

### 3.0.0

* Add [Google Analytics Data API](https://developers.google.com/analytics/devguides/reporting/data/v1) support. [Core Reporting API](https://developers.google.com/analytics/devguides/reporting/core/v4?hl=ja) will be deprecated in 2023.
* Drop support for PHP 5.6

### 2.0.0

* Works as a single WordPress plugin.

### 1.0.0

* First release as composer library.
