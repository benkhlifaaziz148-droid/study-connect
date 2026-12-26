<?php

namespace App\Controller;

use App\Dto\ForgotPasswordRequest;
use App\Dto\ResetPasswordRequest;
use App\Entity\ResetPasswordToken;
use App\Repository\EtudiantRepository;
use App\Repository\ResetPasswordTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * reinitialiserMotDePasse(), in two steps:
 *   1. POST /api/forgot-password {email}            → emails a one-time link (valid 30 minutes)
 *   2. POST /api/reset-password  {token, password}  → sets the new password
 */
#[Route('/api')]
class PasswordResetController extends AbstractController
{
    private const TOKEN_LIFETIME = '+30 minutes';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ResetPasswordTokenRepository $tokens,
    ) {
    }

    #[Route('/forgot-password', name: 'api_forgot_password', methods: ['POST'])]
    public function forgot(
        #[MapRequestPayload] ForgotPasswordRequest $data,
        EtudiantRepository $etudiants,
        MailerInterface $mailer,
        LoggerInterface $logger,
        #[Autowire(env: 'FRONTEND_URL')] string $frontendUrl,
        #[Autowire(env: 'MAILER_FROM')] string $mailerFrom,
        #[Target('password_email.limiter')] RateLimiterFactoryInterface $limiter,
    ): JsonResponse {
        $address = mb_strtolower(trim($data->email));
        // Counted for unknown addresses too, so the limit does not reveal which emails are registered.
        if (!$limiter->create($address)->consume()->isAccepted()) {
            return $this->json(
                ['code' => 429, 'message' => 'Trop de demandes pour cet email. Réessayez dans 15 minutes.'],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $etudiant = $etudiants->findOneBy(['email' => $address]);

        if ($etudiant !== null) {
            // A new request cancels older links.
            $this->tokens->deleteAllFor($etudiant);

            // 32 random bytes → 64 hex chars. Only its hash goes to the database.
            $token = bin2hex(random_bytes(32));
            $this->em->persist(new ResetPasswordToken(
                $etudiant,
                hash('sha256', $token),
                new \DateTimeImmutable(self::TOKEN_LIFETIME),
            ));
            $this->em->flush();

            // Token in the URL fragment (#...): browsers never send it to the server, so it does not
            // appear in server/proxy logs or Referer headers. The React page reads it, then removes it.
            $link = rtrim($frontendUrl, '/') . '/reset-password#token=' . $token;

            $email = (new Email())
                ->from(new Address($mailerFrom, 'StudyConnect'))
                ->to($etudiant->getEmail())
                ->subject('StudyConnect – Réinitialisation de votre mot de passe')
                ->text("Bonjour {$etudiant->getPrenom()},\n\nVous avez demandé à réinitialiser votre mot de passe StudyConnect.\nOuvrez ce lien pour en choisir un nouveau (valable 30 minutes) :\n{$link}\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet email : votre mot de passe reste inchangé.\n\nISET Rades – département Technologies de l'Informatique")
                ->html($this->resetEmailHtml($etudiant->getPrenom(), $link));

            try {
                $mailer->send($email);
            } catch (TransportExceptionInterface $e) {
                $logger->error('Password reset email failed: ' . $e->getMessage());

                return $this->json(
                    ['code' => 503, 'message' => "L'email n'a pas pu être envoyé. Réessayez plus tard."],
                    Response::HTTP_SERVICE_UNAVAILABLE,
                );
            }
        }

        // Same answer whether or not the email exists, so nobody can test which emails are registered.
        return $this->json([
            'message' => 'Si un compte existe pour cet email, un lien de réinitialisation a été envoyé.',
        ]);
    }

    #[Route('/reset-password', name: 'api_reset_password', methods: ['POST'])]
    public function reset(
        #[MapRequestPayload] ResetPasswordRequest $data,
        UserPasswordHasherInterface $hasher,
    ): JsonResponse {
        $resetToken = $this->tokens->findOneBy(['tokenHash' => hash('sha256', $data->token)]);

        if ($resetToken === null || $resetToken->isExpired()) {
            if ($resetToken !== null) {
                $this->em->remove($resetToken);
                $this->em->flush();
            }

            return $this->json(
                ['code' => 400, 'message' => 'Lien de réinitialisation invalide ou expiré.'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        $etudiant = $resetToken->getEtudiant();
        $etudiant->setMotDePasse($hasher->hashPassword($etudiant, $data->password));

        // One-time use: every pending link of this student stops working.
        $this->tokens->deleteAllFor($etudiant);
        $this->em->flush();

        return $this->json(['message' => 'Mot de passe modifié. Vous pouvez vous connecter.']);
    }

    /** HTML version of the email: inline styles only (email clients ignore <style> sheets). Colors = app palette. */
    private function resetEmailHtml(string $prenom, string $link): string
    {
        $prenom = htmlspecialchars($prenom, ENT_QUOTES);
        $link = htmlspecialchars($link, ENT_QUOTES);

        return <<<HTML
            <!doctype html>
            <html lang="fr">
            <body style="margin:0;padding:0;background:#f4f6fb;font-family:'Plus Jakarta Sans',Segoe UI,Arial,sans-serif;color:#1b2250;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6fb;padding:32px 12px;">
                <tr><td align="center">
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #e3e6f0;border-radius:14px;">
                    <tr><td style="padding:28px 28px 0;">
                      <span style="display:inline-block;width:28px;height:28px;line-height:28px;text-align:center;border-radius:8px;background:#fcd34d;color:#1c2260;font-weight:800;">S</span>
                      <span style="margin-left:8px;font-size:15px;font-weight:800;color:#1c2260;vertical-align:middle;">StudyConnect</span>
                    </td></tr>
                    <tr><td style="padding:24px 28px 8px;">
                      <h1 style="margin:0 0 12px;font-size:20px;font-weight:800;color:#1c2260;">Réinitialisation du mot de passe</h1>
                      <p style="margin:0 0 12px;font-size:14px;line-height:1.55;">Bonjour {$prenom},</p>
                      <p style="margin:0 0 20px;font-size:14px;line-height:1.55;color:#5c6490;">
                        Vous avez demandé à réinitialiser votre mot de passe StudyConnect.
                        Cliquez sur le bouton ci-dessous pour en choisir un nouveau.
                      </p>
                      <a href="{$link}" style="display:inline-block;padding:12px 22px;border-radius:8px;background:#1c2260;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">
                        Choisir un nouveau mot de passe
                      </a>
                      <p style="margin:20px 0 0;padding:12px 14px;border-radius:8px;background:#fdf3c4;font-size:12px;line-height:1.5;color:#1b2250;">
                        Ce lien est valable <strong>30 minutes</strong> et ne peut être utilisé qu'une seule fois.
                      </p>
                      <p style="margin:16px 0 0;font-size:12px;line-height:1.5;color:#5c6490;">
                        Si vous n'êtes pas à l'origine de cette demande, ignorez cet email : votre mot de passe reste inchangé.
                      </p>
                      <p style="margin:16px 0 0;font-size:11px;line-height:1.5;color:#8a90b0;word-break:break-all;">
                        Le bouton ne fonctionne pas ? Copiez ce lien dans votre navigateur :<br>{$link}
                      </p>
                    </td></tr>
                    <tr><td style="padding:20px 28px 24px;font-size:11px;color:#8a90b0;border-top:1px solid #eef0f6;">
                      ISET Rades – département Technologies de l'Informatique
                    </td></tr>
                  </table>
                </td></tr>
              </table>
            </body>
            </html>
            HTML;
    }
}
