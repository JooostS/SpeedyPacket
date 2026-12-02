<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Een handeling in de bezorgronde mag niet, bijvoorbeeld een verkeerde QR-code. Het bericht is voor de koerier bedoeld.
 */
class DeliveryRoundException extends RuntimeException {}
