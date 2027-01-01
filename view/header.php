<?php
    require_once __DIR__ . '/../config/config.php';
    $config = (new \Accounting\Config\GlobalConfig())->get();
    $base = '/' . $config["base-directory"] . '/';
?>

<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
</head>
<body>

