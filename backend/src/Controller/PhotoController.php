<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Service\PhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class PhotoController extends AbstractController
{
    /**
     * changerPhoto(): POST /api/me/photo (multipart/form-data, field "photo").
     * Requires the JWT. Replaces the current photo (which can never be removed, only replaced).
     */
    #[Route('/api/me/photo', name: 'api_me_photo', methods: ['POST'])]
    public function upload(
        Request $request,
        #[CurrentUser] Etudiant $etudiant,
        PhotoStorage $storage,
        EntityManagerInterface $em,
    ): JsonResponse {
        $file = $request->files->get('photo');

        $error = $storage->validate($file);
        if ($error === null) {
            try {
                $path = $storage->store($file);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        if ($error !== null) {
            return $this->json(
                ['code' => 422, 'message' => 'Données invalides.', 'violations' => [
                    ['propertyPath' => 'photo', 'title' => $error],
                ]],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $old = $etudiant->getPhoto();
        $etudiant->setPhoto($path);
        $em->flush();
        $storage->delete($old);

        return $this->json($etudiant, context: ['groups' => ['etudiant:read']]);
    }
}
