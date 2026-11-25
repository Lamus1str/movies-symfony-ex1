<?php

namespace App\Controller;

use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use App\Repository\UserRepository;
use App\Entity\User;
use App\Repository\DepartmentRepository;
use Doctrine\ORM\Query\Expr\Join;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class UserController extends AbstractController
{
    public function __construct()
    {
    }

    #[Route('/users', name: 'app_user_list')]
    public function list(UserRepository $ur, EntityManagerInterface $em, Request $request): Response
    {
        $qb = $ur->createQueryBuilder('u');
        $prompt = "";
        $department = "";

        $page = $request->query->get('page', 1);
        if ((int)$page <= 0) {
            $page = 1;
        }

        if ($request->query->has("prompt")) {
            $prompt = $request->query->get("prompt");
        }
        if ($request->query->has('department')) {
            $department = $request->query->get('department');
        }
            //$qb->where('u.firstName LIKE :prompt')
            //    ->orWhere('u.lastName LIKE :prompt')
            //    ->setMaxResults(1)
            //    ->setFirstResult($page - 1)
            //    ->setParameter('prompt', '%' . $prompt . '%');

        $qb->select('u', 'd')
            ->join('u.department', 'd')
            ->leftJoin('u.roles', 'r', Join::WITH)

            ->where('u.firstName LIKE :prompt')
            ->orWhere('u.lastName LIKE :prompt')
            ->setParameter('prompt', '%' . $prompt . '%')

            ->andWhere('d.name LIKE :department')
            ->setParameter('department', '%' . $department . '%')
            ->groupBy('u.id')

            ->setMaxResults(5)
            ->setFirstResult(($page - 1) * 5);

        $users = $qb->getQuery()->getResult();

        return $this->render('user/list.html.twig', [
            'users' => $users,
            'prompt' => $prompt,
            'department' => $department,
            'page' => $page
        ]);
    }

    #[Route('/delete_user', name: 'app_user_delete', methods: ['POST'])]
    public function delete(EntityManagerInterface $em, UserRepository $ur, Request $request): Response
    {
        if ($request->request->has('user_id')) {
            $user_id = $request->request->get('user_id');
            $user = $ur->find($user_id);
            $em->remove($user);
            $em->flush();
        }
        $oldPrompt = $request->request->get('prompt', '');
        $oldPage = $request->request->get('page', '');
        $oldDepartment = $request->request->get('department', '');
        return $this->redirect($this->generateUrl('app_user_list', parameters: [
            'page' => $oldPage,
            'prompt' => $oldPrompt,
            'department' => $oldDepartment
        ]));
    }

    #[Route('/users/change', name: 'app_user_change', methods: ['POST'])]
    public function change(
        EntityManagerInterface $em,
        DepartmentRepository $dr,
        RoleRepository $rr,
        UserRepository $ur,
        Request $request,
        SluggerInterface $slugger,
        ValidatorInterface $validator
    ): Response {
        $id = $request->request->get('user_id');
        if ($id != null) {
            $user = $ur->find($id);
            if ($user != null) {
                $user->setLastName($request->request->get('last_name'));
                $user->setFirstName($request->request->get('first_name'));
                $user->setAge($request->request->get('age'));

                $department =
                    $dr->find($request->request->get('department_id'));
                $user->setDepartment($department);

                foreach ($user->getMyRoles() as $role) {
                    $user->removeRole($role);
                }
                foreach ($request->request->all("roles") as $roleId) {
                    $role = $rr->find($roleId);
                    if ($role !== null) {
                        $user->addRole($role);
                    }
                }

                $image = $request->files->get('image');
                if ($image) {
                    $originalFilename = pathinfo(
                        $image->getClientOriginalName(), PATHINFO_FILENAME
                    );
                    $safeFilename = $slugger->slug($originalFilename);
                    $newFilename =
                        $safeFilename .
                        '-' .
                        uniqid() .
                        '.' .
                        $image->guessExtension();

                    $projectDir = $this->getParameter('kernel.project_dir');
                    try {
                        $image->move(
                            $projectDir . "/public/profile_images",
                            $newFilename
                        );
                    } catch (FileException $e) {
                        // обработка ошибок
                    }

                    $user->setImagePath("/profile_images/" . $newFilename);
                }
                $errors = $validator->validate($user);
                if (count($errors) > 0) {
                    $errorsString = (string) $errors;
                    return $this->render(
                        "user/error_list.html.twig",
                        [
                            "errors" => $errors
                        ]
                    );
                }

                $em->flush();
            }
        }

        return $this->redirectToRoute('app_user_change_form');
    }

    #[Route(
        '/users/change_form',
        name: 'app_user_change_form',
        methods: ['GET']
    )]
    public function change_form(
        Request $request,
        DepartmentRepository $dr,
        RoleRepository $rr,
        UserRepository $ur
    ): Response {
        $id = $request->query->get('user_id');
        if ($id) {
            $user = $ur->find($id);
            if ($user != null) {
                $userRoleIds = [];
                foreach ($user->getMyRoles() as $role) {
                    $userRoleIds[] = $role->getId();
                }

                $departments = $dr->findAll();
                $roles = $rr->findAll();
                return $this->render(
                    'user/change.html.twig',
                    [
                        'user' => $user,
                        'userRoleIds' => $userRoleIds,
                        'departments' => $departments,
                        'roles' => $roles
                    ]
                );
            }
        }
        return $this->redirectToRoute('app_user_list');
    }


    #[Route('/users/create', name: 'app_user_create', methods: ['POST'])]
    public function create(
        EntityManagerInterface $em,
        DepartmentRepository $dr,
        RoleRepository $rr,
        Request $request,
        SluggerInterface $slugger,
        ValidatorInterface $validator
    ): Response {
        $user = new User();
        $user->setLastName($request->request->get('last_name'));
        $user->setFirstName($request->request->get('first_name'));
        $user->setAge($request->request->get('age'));

        $department = $dr->find($request->request->get('department_id'));
        $user->setDepartment($department);

        foreach ($request->request->all("roles") as $roleId) {
            $role = $rr->find($roleId);
            if ($role !== null) {
                $user->addRole($role);
            }
        }

        $image = $request->files->get('image');
        if ($image) {
            $originalFilename =
                pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);
            $safeFilename = $slugger->slug($originalFilename);
            $newFilename =
                $safeFilename .
                '-' .
                uniqid() .
                '.' .
                $image->guessExtension();

            $projectDir = $this->getParameter('kernel.project_dir');
            try {
                $image->move(
                    $projectDir . "/public/profile_images",
                    $newFilename
                );
            } catch (FileException $e) {
                // обработка ошибок
            }

            $user->setImagePath("/profile_images/" . $newFilename);
        }
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $errorsString = (string) $errors;
            return $this->redirectToRoute("app_user_create_form",
                parameters: [
                    "errors" => $errors
                ]
            );
        }

        $em->persist($user);
        $em->flush();

        return $this->redirectToRoute('app_user_create_form');
    }

    #[Route(
        '/users/create_form',
        name: 'app_user_create_form',
        methods: ['GET'],
        defaults: ["errors" => []]
    )]
    public function create_form(
        Request $request,
        DepartmentRepository $dr,
        RoleRepository $rr,
        Array $errors
    ): Response
    {
        $departments = $dr->findAll();
        $roles = $rr->findAll();
        return $this->render(
            'user/create.html.twig',
            [
                'departments' => $departments,
                'roles' => $roles,
                'errors' => $errors
            ]
        );
    }
}
