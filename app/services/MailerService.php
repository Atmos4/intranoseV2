<?php

class MailerFactory
{
    public static function createActivationEmail(string $address, string $token): Mailer
    {
        $template = EmailTemplates::activationEmail($token);
        return Mailer::create()->createEmail($address, $template['subject'], $template['content']);
    }

    public static function createEventPublicationEmail(Event $event, EventRecipientType $recipients_type = EventRecipientType::EVENT_GROUPS): Mailer
    {
        $template = EmailTemplates::eventPublicationEmail($event);
        $mailer = Mailer::create();
        $emails = RecipientResolver::getEventEmails($event, $recipients_type);
        $users = self::formatEmailsForBulk($emails);

        if (!empty($users)) {
            $mailer->createBulkEmails($users, $template['subject'], $template['content']);
        }
        return $mailer;
    }

    public static function createEventCancellationEmail(Event $event, EventRecipientType $recipients_type = EventRecipientType::EVENT_GROUPS): Mailer
    {
        $template = EmailTemplates::eventCancellationEmail($event);
        $mailer = Mailer::create();
        $emails = RecipientResolver::getEventEmails($event, $recipients_type);
        $users = self::formatEmailsForBulk($emails);

        if (!empty($users)) {
            $mailer->createBulkEmails($users, $template['subject'], $template['content']);
        }
        return $mailer;
    }

    public static function createEventMessageEmail(Event $event, Message $message, EventRecipientType $recipients = EventRecipientType::REGISTERED_USERS, $subject = "Nouveau message sur l'évenement"): Mailer
    {
        $template = EmailTemplates::eventMessageEmail($event, $message, $subject);
        $mailer = Mailer::create();
        $emails = RecipientResolver::getEventEmails($event, $recipients);

        logger()->debug("Emails : " . print_r($emails, true));

        $users = self::formatEmailsForBulk($emails);
        if (!empty($users)) {
            $mailer->createBulkEmails($users, $template['subject'], $template['content'])->send();
        }
        return $mailer;
    }

    public static function createGroupMessageEmail(UserGroup $group, Message $message, EventRecipientType $recipients = EventRecipientType::REGISTERED_USERS, $subject = "Nouveau message sur l'évenement"): Mailer
    {
        return self::sendGroupMessage($group->name, (string) $group->id, RecipientResolver::getGroupEmails($group), $message, $subject);
    }

    public static function createClubMessageEmail(Message $message, $subject = "Nouveau message du club"): Mailer
    {
        return self::sendGroupMessage(GroupService::CLUB_NAME, GroupService::CLUB_ID, RecipientResolver::getClubEmails(), $message, $subject);
    }

    private static function sendGroupMessage(string $group_name, string $group_id, array $emails, Message $message, string $subject): Mailer
    {
        $template = EmailTemplates::groupMessageEmail($group_name, $group_id, $message, $subject);
        $mailer = Mailer::create();

        logger()->debug("Emails : " . print_r($emails, true));

        $users = self::formatEmailsForBulk($emails);
        if (!empty($users)) {
            $mailer->createBulkEmails($users, $template['subject'], $template['content'])->send();
        }
        return $mailer;
    }

    public static function formatEmailsForBulk(array $emails): array
    {
        $users = [];
        foreach ($emails as $email) {
            $users[$email['real_email']] = '';
        }
        return $users;
    }

}

class EmailTemplates
{
    public static function activationEmail(string $token): array
    {
        $base_url = env("BASE_URL");

        return [
            'subject' => "Activation du compte " . self::getAppName(),
            'content' => "Voici le lien pour activer ton compte: $base_url/activation?token=$token",
        ];
    }

    private static function getAppName(): string
    {
        return config("name", "Intranose");
    }

    private static function createPrefix(): string
    {
        $name = env("STAGING") ? "[STAGING " . self::getAppName() . "] " : "[" . self::getAppName() . "]";
        $prefix = $name . " - ";
        return $prefix;
    }

    public static function eventPublicationEmail(Event $event): array
    {
        $prefix = self::createPrefix();
        $footer = self::eventEmailFooter($event);

        return [
            'subject' => $prefix . "$event->name",
            'content' => "<h3>Un nouvel événement a été publié sur " . self::getAppName() . " !</h3><br>" . $footer,
        ];
    }

    public static function eventCancellationEmail(Event $event): array
    {
        $prefix = self::createPrefix();
        $base_url = env("BASE_URL");
        $event_name = htmlspecialchars($event->name);
        $club_name = htmlspecialchars(self::getAppName());

        $content = <<<EOD
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background-color:#e8e8e8;margin-top:20px;">
            <tr>
                <td style="padding:10px;">
                    <h3 style="margin:0 0 15px 0;font-size:16px;color:#111111;font-family:Arial,Helvetica,sans-serif;line-height:1.3;">L'événement $event_name a été annulé</h3>
                    <p style="margin:0 0 10px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <strong>Nom :</strong> $event_name<br>
                        <strong>Date de début prévue :</strong> {$event->start_date->format('d/m/Y H:i')}<br>
                        <strong>Date de fin prévue :</strong> {$event->end_date->format('d/m/Y H:i')}<br>
                    </p>
                    <p style="margin:0 0 15px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <a href="$base_url/evenements/$event->id" style="color:#0066cc;text-decoration:underline;">Voir les informations</a>
                    </p>
                    <p style="margin:0;font-size:12px;color:#777777;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        $club_name<br>
                    </p>
                </td>
            </tr>
        </table>
        EOD;

        return [
            'subject' => $prefix . "$event->name : événement annulé",
            'content' => $content,
        ];
    }

    public static function eventMessageEmail(Event $event, Message $message, string $subject): array
    {
        $prefix = self::createPrefix();

        $content = self::buildEventMessageEmailHtml($event, $message, $subject);

        return [
            'subject' => $prefix . "$event->name : $subject",
            'content' => $content,
        ];
    }

    public static function groupMessageEmail(string $group_name, string $group_id, Message $message, string $subject): array
    {
        $prefix = self::createPrefix();
        $content = self::buildGroupMessageEmailHtml($group_name, $group_id, $message, $subject);

        return [
            'subject' => $prefix . "$group_name : $subject",
            'content' => $content,
        ];
    }

    private static function buildGroupMessageEmailHtml(string $group_name, string $group_id, Message $message, string $subject): string
    {
        $footer = self::groupEmailFooter($group_name, $group_id);
        $title = "Groupe \"" . htmlspecialchars($group_name) . "\" : " . $subject;
        return self::buildMessageEmailHtml($title, $message, $footer);
    }

    private static function buildEventMessageEmailHtml(Event $event, Message $message, string $subject)
    {
        $footer = self::eventEmailFooter($event);
        $event_name = htmlspecialchars($event->name);
        $title = $event_name . " : " . $subject;
        return self::buildMessageEmailHtml($title, $message, $footer);
    }

    private static function buildMessageEmailHtml(string $title, Message $message, string $footer): string
    {
        $message_html = (new Parsedown())->text($message->content);
        $sender_name = htmlspecialchars($message->sender->first_name . ' ' . $message->sender->last_name);
        $sent_at = $message->sentAt->format("d/m H:i");

        return <<<EOD
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Linklub Email</title>
        </head>
        <body style="margin:0;padding:0;font-family:Arial,Helvetica,sans-serif;background-color:#ffffff;">
        
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;">
            <tr>
                <td>
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;">
                        <tr>
                            <td style="padding:20px;text-align:center;background-color:#ffffff;">
                                <h1 style="margin:0;font-size:22px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.2;">
                                    $title
                                </h1>
                            </td>
                        </tr>
                    </table>

                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background-color:#e8e8e8;">
                        <tr>
                            <td style="padding:20px;">
                                <p style="margin:0;font-size:12px;color:#777777;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                                    De : $sender_name<br>
                                    Envoyé le : $sent_at<br>
                                </p>
                                <div style="margin:0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                                    $message_html
                                </div>
                            </td>
                        </tr>
                    </table>

                    $footer
                    
                </td>
            </tr>
        </table>
        </body>
        </html>
        EOD;
    }

    private static function eventEmailFooter(Event $event): string
    {
        $base_url = env("BASE_URL");
        $event_date = $event->deadline->format('d/m/Y');
        $event_name = htmlspecialchars($event->name);
        $club_name = htmlspecialchars(self::getAppName());

        return <<<EOD
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background-color:#e8e8e8;margin-top:20px;">
            <tr>
                <td style="padding:10px;">
                    <h3 style="margin:0 0 15px 0;font-size:16px;color:#111111;font-family:Arial,Helvetica,sans-serif;line-height:1.3;">Détails de l'événement</h3>
                    <p style="margin:0 0 10px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <strong>Nom :</strong> $event_name<br>
                        <strong>Date de début :</strong> {$event->start_date->format('d/m/Y H:i')}<br>
                        <strong>Date de fin :</strong> {$event->end_date->format('d/m/Y H:i')}<br>
                        <strong>Deadline d'inscription :</strong> {$event->deadline->format('d/m/Y H:i')}<br>
                    </p>
                    <p style="margin:0 0 15px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <a href="$base_url/evenements/$event->id" style="color:#0066cc;text-decoration:underline;">Voir les informations</a><br>
                        <a href="$base_url/evenements/$event->id/inscription" style="color:#0066cc;text-decoration:underline;">S'inscrire</a>
                    </p>
                    <p style="margin:0;font-size:12px;color:#777777;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        A bientôt pour de nouveaux événements !<br>
                        $club_name<br>
                    </p>
                </td>
            </tr>
        </table>
        EOD;
    }

    private static function groupEmailFooter(string $group_name, string $group_id): string
    {
        $base_url = env("BASE_URL");
        $group_name = htmlspecialchars($group_name);
        $club_name = htmlspecialchars(self::getAppName());

        return <<<EOD
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background-color:#e8e8e8;margin-top:20px;">
            <tr>
                <td style="padding:10px;">
                    <h3 style="margin:0 0 15px 0;font-size:16px;color:#111111;font-family:Arial,Helvetica,sans-serif;line-height:1.3;">Détails du groupe</h3>
                    <p style="margin:0 0 10px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <strong>Nom :</strong> $group_name
                    </p>
                    <p style="margin:0 0 15px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <a href="$base_url/groupes/$group_id" style="color:#0066cc;text-decoration:underline;">Voir les informations</a>
                    </p>
                    <p style="margin:0;font-size:12px;color:#777777;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        Restez connectés avec votre groupe !<br>
                        $club_name<br>
                    </p>
                </td>
            </tr>
        </table>
        EOD;
    }
}

enum EventRecipientType: string
{
    case EVENT_GROUPS = 'event_groups';
    case REGISTERED_USERS = 'registered_users';
    case UNREGISTERED_USERS = 'unregistered_users';
    case UNREGISTERED_AND_DECLINED_USERS = 'unregistered_and_declined_users';
    case ALL_USERS = 'all_users';

    public static function options($is_groups): array
    {
        if ($is_groups) {
            return [
                self::REGISTERED_USERS->value => 'Utilisateurs inscrits',
                self::UNREGISTERED_USERS->value => 'Utilisateurs non inscrits',
                self::UNREGISTERED_AND_DECLINED_USERS->value => 'Utilisateurs non inscrits et réponse négative',
                self::ALL_USERS->value => 'Tous les utilisateurs',
            ];
        }

        return [
            self::EVENT_GROUPS->value => 'Tous les membres des groupes de l\'événement',
            self::REGISTERED_USERS->value => 'Utilisateurs inscrits',
            self::UNREGISTERED_USERS->value => 'Membres des groupes non inscrits',
            self::UNREGISTERED_AND_DECLINED_USERS->value => 'Membres des groupes non inscrits et réponse négative',
            self::ALL_USERS->value => 'Tous les utilisateurs',
        ];
    }
}


class RecipientResolver
{
    public static function getEventEmails(Event $event, EventRecipientType $recipients_type): array
    {
        $users = match ($recipients_type) {
            EventRecipientType::EVENT_GROUPS => $event->groups->isEmpty()
            ? UserService::getActiveUserList()
            : UserService::getGroupMembersForEvent($event),

            EventRecipientType::REGISTERED_USERS => UserService::getRegisteredUsersForEvent($event),
            EventRecipientType::UNREGISTERED_USERS => UserService::getUnregisteredUsersForEvent($event),
            EventRecipientType::UNREGISTERED_AND_DECLINED_USERS => UserService::getUnregisteredUsersForEvent($event, true),
            EventRecipientType::ALL_USERS => UserService::getActiveUserList(),
        };

        return self::expandWithGuardians($users);
    }

    public static function getGroupEmails(UserGroup $group): array
    {
        $members = [];
        foreach ($group->members as $member) {
            $members[$member->id] = $member;
        }
        return self::expandWithGuardians(array_values($members));
    }

    public static function getClubEmails(): array
    {
        return self::expandWithGuardians(UserService::getActiveUserList());
    }

    private static function expandWithGuardians(array $users): array
    {
        $emails = [];
        foreach ($users as $user) {
            if (!empty($user->real_email)) {
                $emails[] = ["real_email" => $user->real_email];
            }
            $guardians = isset($user->guardians) ? $user->guardians : [];
            foreach ($guardians as $guardian) {
                if (!empty($guardian->email)) {
                    $emails[] = ["real_email" => $guardian->email];
                }
            }
        }
        return $emails;
    }
}
