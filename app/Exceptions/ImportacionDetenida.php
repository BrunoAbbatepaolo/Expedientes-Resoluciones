<?php

namespace App\Exceptions;

use RuntimeException;

/** La exportación del SCO no parece completa: se corta antes de grabar. */
class ImportacionDetenida extends RuntimeException {}
