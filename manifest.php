<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$startUrl = baseUrl('index.php');
$scope = rtrim(baseUrl(''), '/') . '/';

$manifest = [
    'id' => $scope,
    'name' => 'PetFinder — Encontre seu melhor amigo',
    'short_name' => 'PetFinder',
    'description' => 'Comunidade unida para encontrar animais desaparecidos e reuni-los com suas famílias.',
    'lang' => 'pt-BR',
    'dir' => 'ltr',
    'start_url' => $startUrl,
    'scope' => $scope,
    'display' => 'standalone',
    'orientation' => 'portrait-primary',
    'background_color' => '#f7f9fc',
    'theme_color' => '#3d6294',
    'categories' => ['social', 'lifestyle', 'utilities'],
    'icons' => [
        [
            'src' => baseUrl('assets/img/icon-192.png'),
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => baseUrl('assets/img/icon-512.png'),
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => baseUrl('assets/img/icon-512.png'),
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'maskable',
        ],
        [
            'src' => baseUrl('assets/img/favicon.svg'),
            'sizes' => 'any',
            'type' => 'image/svg+xml',
            'purpose' => 'any',
        ],
    ],
    'shortcuts' => [
        [
            'name' => 'Reportar Animal Perdido',
            'short_name' => 'Publicar',
            'description' => 'Publique um alerta rápido sem precisar de login',
            'url' => baseUrl('cadastrar_animal.php'),
            'icons' => [['src' => baseUrl('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']],
        ],
        [
            'name' => 'Feed da Comunidade',
            'short_name' => 'Feed',
            'description' => 'Veja os animais perdidos recentes',
            'url' => baseUrl('feed.php'),
            'icons' => [['src' => baseUrl('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']],
        ],
        [
            'name' => 'Recompensas',
            'short_name' => 'Recompensas',
            'description' => 'Alertas com gratificação por reencontro',
            'url' => baseUrl('recompensas.php'),
            'icons' => [['src' => baseUrl('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']],
        ],
    ],
];

echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
