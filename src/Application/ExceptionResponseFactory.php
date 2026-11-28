<?php

namespace Pantono\Core\Application;

use Pantono\Core\Application\Exception\ApiException;
use Pantono\Core\Application\Exception\RequestException;
use Pantono\Core\Security\Exception\TooManyRequestsException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

class ExceptionResponseFactory
{
    public function fromThrowable(\Throwable $e, bool $debug): JsonResponse
    {
        $report = $e instanceof MethodNotAllowedHttpException || $e instanceof \PDOException
            || !($e instanceof RequestException || $e instanceof ApiException || $e instanceof HttpException || $e instanceof \RuntimeException);
        if ($report && function_exists('\Sentry\captureException')) {
            \Sentry\captureException($e);
        }

        if ($e instanceof RequestException) {
            return new JsonResponse(['data' => ['success' => false, 'error' => $e->getMessage(), 'fields' => $e->getFields()]], 400);
        }

        $generic = $e instanceof \PDOException || !($e instanceof ApiException || $e instanceof HttpException || $e instanceof \RuntimeException);
        $data = ['success' => false, 'error' => $generic && !$debug ? 'An Application error occurred. Please try again later.' : $e->getMessage()];
        if ($debug) {
            $data['file'] = $e->getFile();
            $data['line'] = $e->getLine();
            $data['trace'] = $e->getTraceAsString();
        }
        if ($e instanceof TooManyRequestsException) {
            $data['retry_after'] = $e->getRetryAfterSeconds();
        }
        $code = $generic ? 500 : ($e instanceof HttpException ? $e->getStatusCode() : $e->getCode());
        $status = isset(JsonResponse::$statusTexts[$code]) ? $code : 400;
        return new JsonResponse(['data' => $data], $status, $e instanceof HttpException ? $e->getHeaders() : []);
    }
}