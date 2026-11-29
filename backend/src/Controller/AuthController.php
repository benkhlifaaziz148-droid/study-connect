<?php

namespace App\Controller;

use App\Dto\RegisterRequest;
use App\Entity\Etudiant;
use App\Service\PhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api')]
class AuthController extends AbstractController
{
    /**
     * sInscrire(): POST /api/register as multipart/form-data:
     *   nom, prenom, email, password, filiere, annee + photo (file, REQUIRED).
     * Creates the account, hashes the password, stores the photo, returns the student + a JWT.
     * Login itself (POST /api/login) is handled by the firewall, see security.yaml.
     */
    #[Route('/register', name: 'api_register', methods: ['POST'])]
    public function register(
        #[MapRequestPayload] RegisterRequest $data,
        Request $request,
        PhotoStorage $photos,
        UserPasswordHasherInterface $hasher,
        ValidatorInterface $validator,
        EntityManagerInterface $em,
        JWTTokenManagerInterface $jwt,
    ): JsonResponse {
        // 1) The photo is mandatory: no account without a valid image.
        $photoFile = $request->files->get('photo');
        if (($error = $photos->validate($photoFile)) !== null) {
            return $this->json(
                ['code' => 422, 'message' => 'Données invalides.', 'violations' => [
                    ['propertyPath' => 'photo', 'title' => $error],
                ]],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $etudiant = (new Etudiant())
            ->setNom($data->nom)
            ->setPrenom($data->prenom)
            ->setEmail($data->email)
            ->setFiliere($data->filiere)
            ->setAnnee($data->annee);

        // Hash server-side before storing: the plain password never reaches the database.
        $etudiant->setMotDePasse($hasher->hashPassword($etudiant, $data->password));

        // 2) Entity-level rules (unique email) BEFORE writing any file.
        $errors = $validator->validate($etudiant, groups: ['Default']);
        $violations = [];
        foreach ($errors as $error) {
            if ($error->getPropertyPath() !== 'photo') {
                $violations[] = ['propertyPath' => $error->getPropertyPath(), 'title' => $error->getMessage()];
            }
        }
        if ($violations !== []) {
            return $this->json(['code' => 409, 'message' => 'Compte déjà existant.', 'violations' => $violations], Response::HTTP_CONFLICT);
        }

        // 3) Resize + store the photo, then save the student. If saving fails, remove the file.
        try {
            $etudiant->setPhoto($photos->store($photoFile));
        } catch (\InvalidArgumentException $e) {
            return $this->json(
                ['code' => 422, 'message' => 'Données invalides.', 'violations' => [
                    ['propertyPath' => 'photo', 'title' => $e->getMessage()],
                ]],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $em->persist($etudiant);
            $em->flush();
        } catch (\Throwable $e) {
            $photos->delete($etudiant->getPhoto());
            throw $e;
        }

        return $this->json(
            ['token' => $jwt->create($etudiant), 'etudiant' => $etudiant],
            Response::HTTP_CREATED,
            context: ['groups' => ['etudiant:read']],
        );
    }

    /** The logged-in student, read from the JWT. Used by React after login / page reload. */
    #[Route('/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] Etudiant $etudiant): JsonResponse
    {
        return $this->json($etudiant, context: ['groups' => ['etudiant:read']]);
    }
}
