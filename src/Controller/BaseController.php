<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BaseController extends AbstractController
{
    #[Route('/hello/{name}', name: 'hello', defaults: ['name' => 'Чувак'])]
    public function index(string $name): Response
    {
        return $this->render('base/index.html.twig', [
            'name' => $name,
        ]);
    }
}
