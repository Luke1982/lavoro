<?php

namespace App\Domain\Assistant\Actions;

use Attribute;

/**
 * On a controller method whose route only makes sense from the browser that
 * sends it (a device signing up for notifications, a sign-in coming back from
 * Google): not an action the assistant can do for anyone.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class NotForTheAssistant {}
