<?php

namespace App\Service\Google;

/** 404/410 from Google Calendar: typically the "StudyConnect" calendar was deleted by the student. */
final class GoogleNotFoundException extends GoogleApiException
{
}
