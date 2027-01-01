<?php

namespace Accounting\Config;

class GlobalConfig
{
    public function get()
    {
        $globalConfig = require "global-config.php";
        $devConfig = require "develop-config.php";

        // echo "<pre>";
        // print_r($_SERVER);

        if($_SERVER['HTTP_HOST'] === 'localhost' || $_SERVER["HTTP_HOST"] === "127.0.0.1"){
            return array_replace_recursive($globalConfig,$devConfig);
        } else {
            return $globalConfig;
        }
    }
}