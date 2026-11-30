<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A Google sign-in that must not link or create an account (ADR-AS rules in
 * AccountCreationService::resolveGoogleTalent). The message is user-facing and
 * already translated; the controller shows it on the login page.
 */
class GoogleSignInRefused extends RuntimeException {}
