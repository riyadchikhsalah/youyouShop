<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$categories = getCategories();
$siteTitle = $siteTitle ?? 'Youyou Shop';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($siteTitle) ?></title>
    <meta name="description" content="Youyou Shop | متجر رجالي أنيق للأزياء والملابس" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(assetUrl('css/style.css')) ?>?v=20261120093345">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a href="<?= e(urlFor()) ?>" class="logo-box" aria-label="Youyou Shop">
                <span class="logo-mark">Y</span>
                <span class="logo-text">Youyou Shop</span>
            </a>
            <nav class="main-nav" aria-label="التنقل الرئيسي">
                <a href="<?= e(urlFor()) ?>">الرئيسية</a>
                <a href="<?= e(urlFor()) ?>#categories">الأقسام</a>
                <a href="<?= e(urlFor()) ?>#products">منتجاتنا</a>
                <a href="<?= e(urlFor('admin/login.php')) ?>">لوحة التحكم</a>
            </nav>
            <a href="<?= e(urlFor('checkout.php')) ?>" class="btn btn-primary">
                طلبياتك <span class="cart-count" data-cart-count aria-live="polite">0</span>
            </a>
        </div>
    </header>
