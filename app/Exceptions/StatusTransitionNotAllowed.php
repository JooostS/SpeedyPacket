<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * De gevraagde statusovergang staat niet in het statusdiagram, of niet voor deze gebruiker (BR-12).
 */
class StatusTransitionNotAllowed extends RuntimeException {}
