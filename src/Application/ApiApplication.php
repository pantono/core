<?php

namespace Pantono\Core\Application;

use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpFoundation\Request;
use Pantono\Core\Router\Router;

class ApiApplication extends Application
{
    public function bootstrap(): void
    {
        parent::bootstrap();
        $this->initSession();
    }

    public function run(): int
    {
        $this->bootstrap();
        /**
         * @var Router $router
         */
        $router = $this->container->getService('Router');
        $debug = $this->container->getConfig()->getApplicationConfig()->getBooleanValue('debug');
        $kernel = new HttpKernel(
            $this->container->getEventDispatcher(),
            $router,
            new RequestStack(),
            new ArgumentResolver()
        );
        $request = Request::createFromGlobals();
        try {
            $response = $kernel->handle($request);
        } catch (\Exception $e) {
            $response = (new ExceptionResponseFactory())->fromThrowable($e, $debug);
        }
        if ($this->container->getConfig()->getApplicationConfig()->getBooleanValue('security.csrf.enabled', false)) {
            $this->container->getService('CsrfTokenManager')->attachCookie($response, $this->container->getService('Session'));
        }
        $response->send();
        $kernel->terminate($request, $response);
        return 0;
    }
}
