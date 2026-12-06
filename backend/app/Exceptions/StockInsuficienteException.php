<?php

namespace App\Exceptions;

use RuntimeException;

/** Un movimiento dejaría las existencias en negativo. Los controladores la convierten en 422. */
class StockInsuficienteException extends RuntimeException {}
