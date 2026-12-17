<?php

namespace App\Exceptions;

use RuntimeException;

/** Нарушено правило продаж; сообщение — русский текст для человека. */
class ActionRefused extends RuntimeException {}
