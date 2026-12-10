# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/) and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [2.2.0] (Dezember 2026)
### Added
- **Express Checkout** for *PayPal*, *GooglePay*, *ApplePay*

### Fixed
- issues with older mysql/mariadb versions not allowing aliases for `DELETE` queries

## [2.1.1] (November 2026)
### Added
- show mandate and consent text when paying with a stored SEPA type

### Fixed
- Paylater Invoice and Direct Debit don't pass basket data to the UI component

## [2.1.0] (November 2026)
### Added
- dashboard with overview of configured payment methods
- option to save an additional keypair for multiple payment methods at once

### Fix
- always regenerate a new order number instead of relying on a possible stale order number from the session

## [2.0.5] (October 2026)
### Added
- support for **JTL 5.8**

### Fixed
- updated how loading state of UI Components are checked to comply with Unzer and avoid possible issues
- fix issues with sending payment confirmation mails for old orders because of same payment ids due to new keypairs *(payment ids are only unique for the keypair and not across keypais)*

## [2.0.4] (June 2026)
### Added
- support for **JTL 5.7** and **PHP 8.5**
- added support for 2FA redirects for *Invoice*, *Installments*, and *Direct Debit*

### Changed
- updated plugin documentation requirements
- remove *Merchant ID for Insight Portal* from settings as it is not needed anymore

### Fixed
- updated order status logic for *Direct Bank Transfer* due to updated flow where payment status AND transaction status must be considered
- added missing error message after canceling card payments on 3DS redirect page
- added missing "language" to customer object for B2B customers for *Google Pay*
- handle error after canceling *Wero* payment
- issue with customer name being taken from the shipping address instead of the billing address
- issue with B2B customer object for non-UPL payment methods (missing *company* field in address, missing *companyInfo* field)

## [2.0.3] (April 2026)
### Changed
- basket metadata is now set for all payment methods
- german names for installment and and invoice

### Added
- support for COF (Credential on File) payments for *Credit Card*, *PayPal*, and *SEPA Direct Debit*

### Fixed
- issue with *WERO* not working when setting a discount for the payment method
- issue with billing address not being set correctly for UPL payment methods (*Installment*, *Direct Debit*, and *Invoice*) resulting in the customer not being able to use the payment method

## [2.0.2] (February 2026)
### Changed
- changed *iDeal* logo and name to *iDeal - Wero*

### Added
- "Booking Mode" settings to *PayPal* and *Credit Card* to allow either authorization or charge calls
- customer language to api calls

## [2.0.1] (January 2026)
### Fixed
- issue with prepayment not marked as paid in JTL WAWI
- issue with "Email: Confirmation of payment" setting not working correctly

### Changed
- removed "Booking Mode": "Authorization" from **Wero** as it is not supported by all banks
- changed default order of payment methods

## [2.0.0] (December 2025)

> [!CAUTION]
> Version 2.0.0 is a breaking change - remember to test and create backup before updating your LIVE environment.

### Added
- EAA Support, https://docs.unzer.com/online-payments/compliance/eaa/
- **Klarna** Payment Method
- **Wero** Payment Method

### Changed
- Migration from Unzer UI Component V1 to Unzer UI Component V2
- Deprecated payment methods have been replaced with new ones, removed or renamed. For full list see [README.md](README.md) for an updated list.

## [1.8.2] (September 2025)
### Added
- added JTL 5.6 compatability

## [1.8.1] (June 2025)
### Added
- added JTL 5.5 and PHP 8.4 compatability

## [1.8.0] (February 2025)
### Added
- added new Unzer Direct Bank Transfer

### Changed
- updated Unzer PHP SDK to 3.11.0
- set client ip on api requests

### Fixed
- only set payment status to paid and send confirmation mail if current status is not paid yet

## [1.7.0] (November 2024)
### Added
- added new Apple Pay v2

### Changed
- marked old Apple Pay integration as deprecated

## [1.6.4] (November 2024)
### Added
- added JTL 5.4 compatability

## [1.6.3] (September 2024)
### Added
- added missing input validation for card holder in Credit Card UI Component

### Fixed
- fixed an issue when JTL calls payment methods while the plugin is deactivated

## [1.6.2] (September 2024)
### Removed
- removed bank field from EPS payment method

## [1.6.1] (August 2024)
### Added
- added "Card Holder" field to credit cards to comply with the visa card payment changes (https://docs.unzer.com/news/articles/visa-mandatory-field-updates-2024/)
- added Customer Address to all customer objects

## [1.6.0] (July 2024)
### Added
- add **TWINT** payment method
- updated Unzer PHP SDK to 3.7.0

## [1.5.3] (July 2024)
### Changed
- deactivate **Giropay** payment method, as GiroPay has discontinued the service

## [1.5.2] (June 2024)
### Added
- added acquirer country code setting to Google Pay

### Removed
- removed "Discover" and "JCB" from supported card networks for Google Pay

## [1.5.1] (June 2024)
### Fixed
- fixed error handling / error messages when deleting or saving an invalid key pair

## [1.5.0] (May 2024)
### Added
- added new payment method **Google Pay**

## [1.4.2] (May 2024)
### Changed
- only show the payment methods for their supported countries and currencies. This affects the following payment methods: *Alipay*, *EPS*, *Giropay*, *Prepayment*, *Przelewy24*, *SEPA Direct Debit*, *Direct Debit*, *SOFORT*, *WeChat Pay*, *iDEAL*, *Bancontact*, *Installment*, *Invoice*

## [1.4.1] (April 2024)
### Changed
- reduce Unzer UI Component fields if they are already filled by the shop
- Unzer Direct Debit only available for EUR

### Fixed
- Validation of the Unzer UI Components
- use correct currency factor for instalments

## [1.4.0] (April 2024)
### Added
- New Payment Method **Unzer Direct Debit**
- Missing Translations

### Fixed
- prefill birthday field if alreay set by shop
- fixed issue with unzer ui component validation
- fixed issue with session new being cleared correctly when changing shipping/billing address in the checkout

### Changed
- updated payment and system requirements in the documenation

## [1.3.2] (January 2024)
### Fixed:
- Fixed issue with API Call in Settings after fresh install

## [1.3.1] (January 2024)
### Added
- Added Key Pair Management
- Added new payment method **Unzer Instalment**
- Added support for PHP 8.2 und PHP 8.3
- Added improved error handling for api errors

## Changed
- updated Unzer SDK
- highlight deprecated payment methods


## [1.3.0] (August 2023)
### Added
- Added LICENSE and NOTICE

### Changed
- Changed Payment Method name from Unzer Invoice to Unzer Invoice (Paylater)

### Fixed
- Clear Plugin Session on the order status page in case that a user aborted its payment process

### Removed
- Removed deprecated Payment Method **Unzer Instalment**/**Unzer Ratenkauf**
- Removed deprecated Payment Method **Unzer Bank Transfer**/**Unzer Direktüberweisung**

## [1.2.1] (February 2023)
### Added
- Added compatability for **JTL 5.2 and PHP 8.1**
- Added debug logs for the shipping API call
- Added Reference Text for cancellations

## Changed
- Show Invoice ID in Order Detail only if either local invoice id or invoice id from the API response is available
- Hide Unzer Insight Portal Button as the correct link to the order cannot be determined reliably

### Fixed
- Locale Mapping for Unzer UI Component
- Fixed unzer applepay debugging when in sandbox mode
- Fixed issue with submit button staying disabled on invalid input on the additional checkout step
- Fixed rounding issue in total gross amount API field

## [1.2.0] (November 2022)
### Added
- Added Bancontact as payment method
- Added Unzer Rechnung (Buy Now, Pay Later) as payment method
- Added option to disable automatic setting of incoming payments

### Changed
- Unzer SDK version updated to 1.2.0.0

## [1.1.0] (July 2022)
### Added
- Added company info to customer object
- Added verification and notification if frontend URLs have changed due to JTL/plugin updates and how to correct them
- Added VAT amount to shopping cart object
- Added ApplePay payment method

### Changed
- Unzer SDK version updated to 1.1.4.2
- Remove default value for payment method selection, as the NOVA theme already has a back button in the additional payment step.

### Fixed
- Fixed an issue with instalments sending incorrect/temporary order numbers to Unzer
- Fixed an unhandled error when retrieving refunds in the backend
- Fixed problem with umlauts in intermediate payment step encoded with HTML entities instead of UTF-8
- Fixed problem with cancelling Invoice (Secured) orders before they are completed
- Fixed problem with wrong order number in order confirmation emails

## [1.0.2] (March 2022)
### Added
- add minimum customer info (name and email) to all payments

### Changed
- use short id as transaction id in payment history (WaWi)

### Fixed
- set default db engine and charset when creating database tables to avoid issues due to weird defaults
- add error handling to avoid issues in the frontend when API is not callable *(ie missing keys)*
- fix issue with -0.0 beeing interpreted as negative in the unzer api
- potential fix for mismatch of order ids between the unzer insight portal and the shop
- error in the placeholder of the public key setting in the backend


## [1.0.1] (November 2021)
### Added
- JTL Shop 5.1 Compatability
- JTL WaWi 1.6 Compatability
- PHP 8.0 Compatability

### Fixed
- typo in SQL Query
- diplay error for cancellations with the same ID but different charges
- problem in validation resulting in not being able to use vouchers/coupons in the last checkout step

## [1.0.0] (July 2021)
### Added
- Initial Release
