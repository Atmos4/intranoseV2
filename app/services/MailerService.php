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

    /**
     * Sends a single email for a conversation message to all members of its groups (or the whole club),
     * deduplicated across groups, without the sender, with the sender as Reply-To.
     */
    public static function createConversationMessageEmail(Conversation $conversation, Message $message): Mailer
    {
        $template = EmailTemplates::conversationMessageEmail($conversation, $message);
        $mailer = Mailer::create();

        $users = self::formatEmailsForBulk(RecipientResolver::getConversationEmails($conversation));
        $sender = $message->sender;
        if (!empty($sender->real_email)) {
            unset($users[$sender->real_email]);
            $mailer->replyTo($sender->real_email, $sender->first_name . ' ' . $sender->last_name);
        }

        logger()->debug("Emails : " . print_r(array_keys($users), true));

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

    public static function conversationMessageEmail(Conversation $conversation, Message $message): array
    {
        $group_names = $conversation->is_club
            ? [GroupService::CLUB_NAME]
            : $conversation->groups->map(fn($g) => $g->name)->toArray();
        $subject = $conversation->name ?: "Nouveau message";

        $quoted_names = array_map(fn($n) => "\"" . htmlspecialchars($n) . "\"", $group_names);
        $label = (count($group_names) > 1 ? "Groupes " : "Groupe ") . self::summarizeNames($quoted_names, 3);
        $title = $label . " : " . htmlspecialchars($subject);
        // The footer keeps the full list of groups
        $footer = self::conversationEmailFooter($conversation, $group_names);

        return [
            'subject' => self::createPrefix() . self::summarizeNames($group_names, 2, 40) . " : $subject",
            'content' => self::buildMessageEmailHtml($title, $message, $footer),
        ];
    }

    /**
     * Joins at most $max names (and at most $max_length characters when given),
     * then adds "+N" for the names left out: "A, B +3".
     */
    private static function summarizeNames(array $names, int $max, ?int $max_length = null): string
    {
        $shown = [];
        foreach ($names as $name) {
            $candidate = implode(", ", [...$shown, $name]);
            if (count($shown) >= $max || ($shown && $max_length !== null && mb_strlen($candidate) > $max_length)) {
                break;
            }
            $shown[] = $name;
        }
        $hidden = count($names) - count($shown);
        return implode(", ", $shown) . ($hidden > 0 ? " +$hidden" : "");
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

    private static function conversationEmailFooter(Conversation $conversation, array $group_names): string
    {
        $base_url = env("BASE_URL");
        $groups = htmlspecialchars(implode(", ", $group_names));
        $groups_label = count($group_names) > 1 ? "Groupes" : "Groupe";
        $club_name = htmlspecialchars(self::getAppName());

        return <<<EOD
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background-color:#e8e8e8;margin-top:20px;">
            <tr>
                <td style="padding:10px;">
                    <h3 style="margin:0 0 15px 0;font-size:16px;color:#111111;font-family:Arial,Helvetica,sans-serif;line-height:1.3;">Détails de la conversation</h3>
                    <p style="margin:0 0 10px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <strong>$groups_label :</strong> $groups
                    </p>
                    <p style="margin:0 0 15px 0;font-size:14px;color:#333333;font-family:Arial,Helvetica,sans-serif;line-height:1.4;">
                        <a href="$base_url/messages/conversation/{$conversation->id}" style="color:#0066cc;text-decoration:underline;">Voir la conversation</a>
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

        return self::expandRecipients($users);
    }

    /** Members of all the conversation's groups (or the whole club), each user once, expanded with expandRecipients() */
    public static function getConversationEmails(Conversation $conversation): array
    {
        if ($conversation->is_club) {
            $members = UserService::getActiveUserList();
        } else {
            $members = [];
            foreach ($conversation->groups as $group) {
                foreach ($group->members as $member) {
                    $members[$member->id] = $member;
                }
            }
            $members = array_values($members);
        }
        return self::expandRecipients($members);
    }

    /**
     * Emails of the given users, plus their guardians and the family leaders
     * of users who are not family leaders themselves. Same rule for every email.
     */
    private static function expandRecipients(array $users): array
    {
        return array_merge(self::expandWithGuardians($users), self::getFamilyLeaderEmails($users));
    }

    /** Emails of the family leaders of the given users who are not family leaders themselves */
    private static function getFamilyLeaderEmails(array $users): array
    {
        $family_ids = [];
        foreach ($users as $user) {
            if (!$user->family_leader && $user->family) {
                $family_ids[$user->family->id] = true;
            }
        }
        if (!$family_ids) {
            return [];
        }
        $emails = em()->createQuery('
            SELECT DISTINCT fl.real_email
            FROM User fl
            WHERE IDENTITY(fl.family) IN (:fids)
            AND fl.family_leader = true
            AND fl.real_email IS NOT NULL AND fl.real_email != \'\'
            ')
            ->setParameter("fids", array_keys($family_ids))
            ->getSingleColumnResult();
        return array_map(fn($e) => ["real_email" => $e], $emails);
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
