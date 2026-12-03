<?php

declare( strict_types=1 );

namespace Tests\Fixtures\Forms;

use ArtisanPackUI\EcommerceStorefrontInertia\Forms\SimpleForm;

/**
 * A satellite-style form that says "no stepper" with an explicit null.
 */
class NullQuantityForm extends SimpleForm
{
    public function props( array $state = [] ): array
    {
        return [ 'showQuantity' => null ];
    }
}
