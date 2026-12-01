---
title: Addresses
menu_order: 80
meta_description: Change the region lists, postcode formats and postcode examples the storefront's checkout and address book forms use.
---

# Addresses

The checkout's address step and the account's address book share one address form. Its fields follow the country the shopper picks: the region is a list for some countries and free text for the rest, the postcode field has the country's own label and an example, and a postcode in the wrong format is refused. `ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressFormats` holds these rules, and three filters change them.

| Filter | Value | Default |
| --- | --- | --- |
| `ap.ecommerceStorefrontInertia.address.regions` | Country code => `[ region code => name ]` | `AddressFormats::REGIONS` |
| `ap.ecommerceStorefrontInertia.address.postcodePatterns` | Country code => a PCRE pattern | `AddressFormats::POSTCODE_PATTERNS` |
| `ap.ecommerceStorefrontInertia.address.postcodeExamples` | Country code => an example postcode | `AddressFormats::POSTCODE_EXAMPLES` |

Country codes are ISO 3166-1 alpha-2, in uppercase.

## Regions

A country with a region list shows a select; any other country shows a text field.

```php
addFilter( 'ap.ecommerceStorefrontInertia.address.regions', function ( array $regions ): array {
	$regions['IE'] = [
		'D' => 'Dublin',
		'C' => 'Cork',
		'G' => 'Galway',
	];

	return $regions;
} );
```

Names that aren't non-empty strings are dropped. Saved addresses show the region's name in place of its code when the code is in the list.

## Postcode formats

A postcode that doesn't match its country's pattern is refused when the form is saved. A country with no pattern accepts any postcode.

```php
addFilter( 'ap.ecommerceStorefrontInertia.address.postcodePatterns', function ( array $patterns ): array {
	$patterns['IE'] = '/^[A-Z]\d[\dW]\s?[A-Z\d]{4}$/i';

	unset( $patterns['GB'] );

	return $patterns;
} );
```

A pattern that isn't a valid regular expression is ignored, so a typo can't block checkout.

## Postcode examples

The example shows under the postcode field as "For example: {example}".

```php
addFilter( 'ap.ecommerceStorefrontInertia.address.postcodeExamples', function ( array $examples ): array {
	$examples['IE'] = 'D02 X285';

	return $examples;
} );
```

## Where the formats reach the page

Address forms carry the current country's format in their props (`StorefrontAddressFormat` in `-core`). When the shopper picks another country, the React or Vue form asks the `address-format` route (`GET shop/address-format?country=IE`) for that country's format as JSON, so the change applies without reloading the page.

## Related

- [Checkout](../checkout.md)
- [Customer account](../usage/customer-account.md): the address book.
- [Hooks reference](../reference/hooks.md)
