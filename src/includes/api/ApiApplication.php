<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2022-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

final class ApiApplication
{
    public const API_OWNER_GENERAL = 0;      #
    public const API_OWNER_EXTENSION = 1;    # Marks the method was added by an extension
    public const API_OWNER_CONTROLPANEL = 2; # Marks the method is used in control panel and admin rights are required

    public function __construct(
        private readonly ApplicationContext $app
    ) {
    }

    public static function isApiRequest(): bool
    {
        if (isset($_GET['_api'])) {
            return true;
        }

        if (!Env::instance()->useRewrite()) {
            return false;
        }

        $apiPrefix = rtrim(apiMakeUrl('', null, false), '/');
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

        return $path !== '' && ($path === $apiPrefix || str_starts_with($path, $apiPrefix. '/'));
    }

    public function run(bool $contextInitialized = false): ApiResponse
    {
        try {
            if (!$contextInitialized) {
                initSessionContext(MTTSessionPolicy::Required);
                initLanguage();
                loadAndInitExtensions();
            }

            EmailNotifier::register();

            $this->registerControllers();

            return $this->handle();
        }
        catch (HttpException $e) {
            return $e->toResponse();
        }
        catch (Throwable $e) {
            logThrowable($e);
            if (MTT_DEBUG) {
                $c = get_class($e);
                $errText = "$c: '". $e->getMessage(). "' in ". $e->getFile(). ":". $e->getLine();
                // if (count($e->getTrace()) > 0) {
                //     $errText .= "\n". $e->getTraceAsString();
                // }
            }
            else
                $errText = 'Internal server error';
            return new ErrorApiResponse($errText, 500);
        }
    }

    private function handle(): ApiResponse
    {
        /** @var array<string, array<string, array{0: class-string, 1: string, 2?: bool, 3?: int}>> $endpoints */
        $endpoints = require MTTINC. 'api/routes.php';

        $this->addExtensionEndpoints($endpoints);

        $req = new ApiRequest();

        # All API requests have to check a CSRF token, except only this. //TODO: re-make
        if ($req->path !== '/session' && $req->path !== '/cp/backup/downloadLink') {
            check_token();
        }

        # Control Panel API routes (lazy loading of classes)
        if (str_starts_with($req->path, '/cp/')) {
            if (defined('MTT_DEMO')) {
                return new JsonApiResponse([ 'ok' => true, 'msg' => __('demo_mode', true) ], 200);
            }
            ControlPanelApiController::mergeEndpoints($endpoints);
        }

        $errorResponse = $this->applyMethodOverride($req);
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $context = RequestContext::fromGlobals($req, $this->app);
        $context->resetTargetUser(); // target user is set by controllers for /user/{username}/... routes

        return $this->dispatch($endpoints, $req, new ApiResponse(), $context);
    }

    private function registerControllers(): void
    {
        require_once(MTTINC. 'api/RequestContext.php');
        require_once(MTTINC. 'api/TaskPresenter.php');
        require_once(MTTINC. 'api/ListsController.php');
        require_once(MTTINC. 'api/TasksController.php');
        require_once(MTTINC. 'api/TagsController.php');
        require_once(MTTINC. 'api/AuthController.php');
        require_once(MTTINC. 'api/ExtSettingsController.php');
        require_once(MTTINC. 'api/AccessControl.php');
    }

    /**
     * @param array<string, array<string, array{0: class-string, 1: string, 2?: bool, 3?: int}>> $endpoints
     */
    private function addExtensionEndpoints(array &$endpoints): void
    {
        foreach (MTTExtensionLoader::loadedExtensions() as $instance) {
            if ($instance instanceof MTTHttpApiExtender) {
                $newRoutes = $instance->extendHttpApi();
                foreach ($newRoutes as $endpoint => $methods) {
                    $endpoint = '/ext/'. $instance::bundleId. $endpoint;
                    foreach ($methods as $k => &$v) {
                        // Mark as extension method
                        $v[3] = self::API_OWNER_EXTENSION;
                    }
                    $endpoints[$endpoint] = $methods;
                }
            }
        }
    }

    private function applyMethodOverride(ApiRequest $req): ?ApiResponse
    {
        # Simulate REST API http methods
        if ($req->method !== 'GET' && $req->contentType === 'application/json') {
            if ($req->decodeJsonBody() === false) {
                return new ErrorApiResponse("Failed to parse JSON body", 500);
            }
            if (isset($req->jsonBody['_method'])) {
                if (!is_string($req->jsonBody['_method'])) {
                    return new ErrorApiResponse("Unexpected method", 500);
                }
                $req->method = strtoupper($req->jsonBody['_method']);
                unset($req->jsonBody['_method']);
            }
        }
        return null;
    }

    /**
     * @param array<string, array<string, array{0: class-string, 1: string, 2?: bool, 3?: int}>> $endpoints
     */
    private function dispatch(array $endpoints, ApiRequest $req, ApiResponse $response, RequestContext $context): ApiResponse
    {
        $access = new AccessControl($context);

        foreach ($endpoints as $search => $methods) {
            $m = [];
            if (!preg_match("#^$search$#", $req->path, $m)) {
                continue;
            }

            $classDescr = $methods[$req->method] ?? null;
            if (is_null($classDescr)) {
                return new ErrorApiResponse("Unknown method for resource", 405);
            }
            if (!is_array($classDescr) || count($classDescr) < 2 || !is_string($classDescr[0]) || !is_string($classDescr[1])) {
                return new ErrorApiResponse("Incorrect method definition", 500);
            }

            $class = $classDescr[0];
            $classMethod = $classDescr[1];
            $endpointOwner = $classDescr[3] ?? self::API_OWNER_GENERAL;

            if (!is_subclass_of($class, ApiController::class)) {
                return new ErrorApiResponse("Incorrect controller class", 500);
            }

            if (self::API_OWNER_EXTENSION === $endpointOwner) {
                # $classDescr[2] = true marks method as public (for guests and users)
                # if not set - only logged users can use it
                if (false == ($classDescr[2] ?? false)) {
                    $access->checkWriteAccess();
                }
            }
            else if (self::API_OWNER_CONTROLPANEL === $endpointOwner) {
                $access->checkAdminAccess();
            }

            $args = array_slice($m, 1);
            if (self::API_OWNER_EXTENSION === $endpointOwner) {
                $args = isset($m[1]) ? [$m[1]] : [];
            }

            if (method_exists($class, $classMethod)) {
                $instance = new $class($req, $response, $access, $context);
                $instance->$classMethod(...$args);
                return $instance->response();
            }

            if (MTT_DEBUG) {
                return new ErrorApiResponse("Class method $class:$classMethod() not found", 405);
            }
            return new ErrorApiResponse("Class method not found", 405);
        }

        if (MTT_DEBUG) {
            return new ErrorApiResponse("Unknown endpoint: {$req->method} {$req->path}", 404);
        }
        return new ErrorApiResponse("Unknown endpoint", 404);
    }

}


class ControlPanelApiController
{
    /**
     * @return array<MTTControlPanelHttpApiExtender>
     */
    static function registeredClasses(): array
    {
        require_once(MTTINC. 'api/BackupController.php');
        require_once(MTTINC. 'api/UpdaterController.php');

        return [
            MTTBackup\BackupController::class,
            MTTUpdater\UpdaterController::class,
        ];
    }

    static function mergeEndpoints(array &$a): void
    {
        foreach (self::registeredClasses() as $class) {
            if (!is_a($class, MTTControlPanelHttpApiExtender::class, true)) {
                continue;
            }

            $endpoints = $class::extendControlPanelHttpApi();
            foreach ($endpoints as $endpoint => $methods) {
                $endpoint = '/cp'. $endpoint;
                foreach ($methods as $k => &$v) {
                    $v[3] = ApiApplication::API_OWNER_CONTROLPANEL;
                }
                $a[$endpoint] = $methods;
            }
        }
    }
}

