<?php

namespace App\Services\Validation;

use RuntimeException;

/** Respons AI gagal validasi skema (AIV-11). Pesan hanya menyebut aturan yang dilanggar, tanpa isi respons. */
class AiOutputInvalid extends RuntimeException {}
