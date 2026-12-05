<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

it('keeps quiz route names, methods, URIs, and controller actions unique', function () {
    $quizRoutes = collect(Route::getRoutes())
        ->filter(fn (RoutingRoute $route) => str_contains(strtolower($route->uri()), 'quiz')
            || str_contains(strtolower($route->uri()), 'kuis'))
        ->values();

    $duplicateNames = $quizRoutes
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->filter()
        ->duplicates()
        ->values();
    $duplicateMethodsAndUris = $quizRoutes
        ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
            ->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => $method.' '.$route->uri()))
        ->duplicates()
        ->values();
    $invalidActions = $quizRoutes
        ->filter(fn (RoutingRoute $route) => $route->getControllerClass() !== null
            && (! class_exists($route->getControllerClass())
                || ! method_exists($route->getControllerClass(), $route->getActionMethod())))
        ->map(fn (RoutingRoute $route) => $route->uri().' -> '.$route->getActionName())
        ->values();

    expect($duplicateNames)->toBeEmpty()
        ->and($duplicateMethodsAndUris)->toBeEmpty()
        ->and($invalidActions)->toBeEmpty();
});
