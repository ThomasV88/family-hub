<?php

namespace App\Medical\Ai;

/** Outcome of the minimal keep-alive call; content-free. */
enum PingResult: string
{
    case Ok = 'ok';
    case Auth = 'auth';
    case Quota = 'quota';
    case Failed = 'failed';
}
