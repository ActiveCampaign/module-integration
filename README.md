ACTIVECAMPAIGN extension for Magento 2.3 and 2.4
<!--Name of the project -->

ACTIVECAMPAIGN extension for Magento 2.3 and 2.4
Compatible with Community Edition, Commerce and Cloud
ActiveCampaign gives you the email marketing, marketing automation,
and CRM tools you need to create incredible customer experiences.
<!-- Write description here -->

## System Requirements
* PHP 7.4/8
* Magento 2.3/2.4
* Elastic Search 7
* RabbitMQ
<!-- mention all the system requirements -->

## Running the unit tests
`docker run --rm -v "$PWD":/app -w /app php:8.3-cli sh -c 'curl -sSfL https://phar.phpunit.de/phpunit-10.5.phar -o /tmp/phpunit && php /tmp/phpunit'` (on PHP 7.4 use `php:7.4-cli` and `phpunit-9.6.phar`).
