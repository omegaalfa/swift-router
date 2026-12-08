<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Router;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface as OmegaMiddlewareInterface;
use Psr\Http\Server\MiddlewareInterface as PsrMiddlewareInterface;

class TreeNode
{
    /** @var array<string, TreeNode> */
    public array $children = [];

    /** @var array<int, OmegaMiddlewareInterface|PsrMiddlewareInterface|callable> */
    public array $middlewares = [];

    /**
     * @var TreeNode|null
     */
    public ?TreeNode $paramChild = null;

    /**
     * @var string|null
     */
    public ?string $paramName = null;

    public ?string $paramSuffix = null;

    /** @var array<string, TreeNode> Ramos paramétricos indexados pelo sufixo. */
    public array $paramChildren = [];

    /** @var bool */
    public bool $isEndOfRoute = false;

    /** @var callable|null */
    public $handler = null;

    /**
     * @var string|null
     */
    public ?string $routeName = null;

    /**
     * @var array<string, string>
     */
    public array $constraints = [];

    /** @var list<string> */
    public array $parameterNames = [];

    /** Identidade interna estável da rota terminal. */
    public int $routeId = 0;
}
