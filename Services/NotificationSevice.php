<?php

namespace Accounting\Service;

class Notifications
{
    public function successMessage(string $message)
    {
        echo "<div class='notification success'>{$message}</div>";
    }

    public function errorMessage(string $message)
    {
        echo "<div class='notification error'>{$message}</div>";
    }

    public function infoMessage(string $message)
    {
        echo "<div class='notification info'>{$message}</div>";
    }
}