<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The ten activities supported by the calorie engine.
 *
 * The string values are the public API identifiers stored in
 * `activity_logs.activity_type` and accepted by `POST /api/activities`.
 */
enum ActivityType: string
{
    case Walking = 'walking';
    case Running = 'running';
    case Cycling = 'cycling';
    case Swimming = 'swimming';
    case StrengthTraining = 'strength_training';
    case Hiit = 'hiit';
    case JumpRope = 'jump_rope';
    case Rowing = 'rowing';
    case Elliptical = 'elliptical';
    case Yoga = 'yoga';
}
