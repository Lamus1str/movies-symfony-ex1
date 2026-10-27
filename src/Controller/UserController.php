<?php

namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Repository\UserRepository;
use App\Entity\User;
use App\Repository\DepartmentRepository;
use App\Entity\Department;
use Doctrine\ORM\Query\Expr\Join;

final class UserController extends AbstractController
{
    private array $users;
    private array $lastNames;

    private function updateLastNames(): void
    {
        $this->lastNames = [];
        foreach ($this->users as $user) {
            if (!in_array($user["last_name"], $this->lastNames)) {
                $this->lastNames[] = $user["last_name"];
            }
        }
    }

    public function __construct()
    {

        $this->users = [];
        $inputUsers = [
            ['Иван', "Алмазов", 19],
            ['Денис', "Смирнов", 18],
            ['Антон', "Марышев", 18],
            ["Александр", "Черных", 28],
            ["Мария", "Долгих", 34],
            ["Дмитрий", "Белых", 41],
            ["Анна", "Красных", 23],
            ["Сергей", "Седых", 37],
            ["Елена", "Черных", 29],
            ["Андрей", "Долгих", 45],
            ["Ольга", "Белых", 31],
            ["Максим", "Красных", 26],
            ["Татьяна", "Седых", 38],
            ["Иван", "Черных", 52],
            ["Наталья", "Долгих", 27],
            ["Артем", "Белых", 33],
            ["Екатерина", "Красных", 24],
            ["Николай", "Седых", 49],
            ["Светлана", "Черных", 36],
            ["Михаил", "Долгих", 42],
            ["Ирина", "Белых", 30],
            ["Алексей", "Красных", 55],
            ["Юлия", "Седых", 22],
            ["Роман", "Черных", 39],
            ["Ксения", "Долгих", 28],
            ["Павел", "Белых", 47],
            ["Виктория", "Красных", 35],
            ["Егор", "Седых", 21],
            ["Алиса", "Черных", 32],
            ["Владимир", "Долгих", 58],
            ["Дарья", "Белых", 26],
            ["Константин", "Красных", 44],
            ["Полина", "Седых", 19],
            ["Денис", "Черных", 40],
            ["Маргарита", "Долгих", 33],
            ["Антон", "Белых", 29],
            ["Валерия", "Красных", 25],
            ["Георгий", "Седых", 51],
            ["София", "Черных", 20],
            ["Владислав", "Долгих", 37],
            ["Евгения", "Белых", 46],
            ["Олег", "Красных", 53],
            ["Вероника", "Седых", 31]
        ];
        $id = 1;
        foreach ($inputUsers as $user) {
            $this->users[] = [
                'id' => $id,
                'first_name' => $user[0],
                'last_name' => $user[1],
                'age' => $user[2]
            ];
            $id++;
        }
        $this->updateLastNames();
    }

    #[Route('/user_old', name: 'app_user')]
    public function index(Request $request): Response
    {
        $age = $request->query->get('age');
        $last_name = $request->query->get('last_name');

        if (empty($age) && empty($last_name)) {
            return $this->render('user/index_old.html.twig', [
                'users' => $this->users,
                'last_names' => $this->lastNames,
            ]);
        } else {
            $result = [];
            foreach ($this->users as $user) {
                $isMatch =
                    (empty($age) || $age == $user['age'])
                    &&
                    (empty($last_name) || $last_name == $user['last_name']);

                if ($isMatch) {
                    $result[] = $user;
                }
            }
            return $this->render('user/index_old.html.twig', [
                'users' => $result,
                'last_names' => $this->lastNames,
            ]);
        }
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

            ->setMaxResults(1)
            ->setFirstResult($page - 1);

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
        return $this->redirect($this->generateUrl('app_user_list',parameters: [
            'page' => $oldPage,
            'prompt' => $oldPrompt,
            'department' => $oldDepartment
        ]));
    }

    #[Route('/create_user', name: 'app_user_create', methods: ['POST'])]
    public function create(EntityManagerInterface $em, DepartmentRepository $dr, Request $request)
    {
        $user = new User();
        $user->setLastName($request->request->get('last_name'));
        $user->setFirstName($request->request->get('first_name'));
        $user->setAge($request->request->get('age'));
        $department = $dr->find($request->request->get('department_id'));
        $user->setDepartment($department);
        $em->persist($user);
        $em->flush();

        return $this->redirectToRoute('app_user_create_form');
    }

    #[Route('/create_user_form', name: 'app_user_create_form', methods: ['GET'])]
    public function create_form(Request $request, DepartmentRepository $dr): Response
    {
        $departments = $dr->findAll();
        return $this->render(
            'user/create.html.twig',
            [
                'departments' => $departments
            ]
        );
    }
}
