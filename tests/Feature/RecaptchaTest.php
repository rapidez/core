<?php

namespace Rapidez\Core\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Http\Controllers\ConfigController;
use Rapidez\Core\Tests\TestCase;

class RecaptchaTest extends TestCase
{
    #[Test]
    public function only_mutations_with_recaptcha_v3_enabled_are_exposed()
    {
        config()->set('rapidez.magento-defaults.recaptcha_frontend/type_for/customer_forgot_password', 'recaptcha_v3');
        config()->set('rapidez.magento-defaults.recaptcha_frontend/type_for/newsletter', 'invisible');

        $this->assertEqualsCanonicalizing(
            ['requestPasswordResetEmail', 'resetPassword'],
            (new ConfigController)->getRecaptchaMutations(),
        );
    }
}
