<?php
    $base = '/' . $config["base-directory"] . '/';
    function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
?>

<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= escape($pageTitle ?? 'Buchhaltung') ?></title>
    <link rel="stylesheet" href="<?= escape($base . 'assets/css/style.css') ?>">
    <?php if (!empty($pageStylesheet)): ?>
        <link rel="stylesheet" href="<?= escape($base . 'assets/css/' . $pageStylesheet) ?>">
    <?php endif; ?>
</head>
<body>

