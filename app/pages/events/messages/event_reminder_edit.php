<?php
restrict_access();
$event_id = get_route_param('event_id');
$event = em()->find(Event::class, $event_id);
$me_user = User::getMain();
$v = new Validator(action: "new_message");

$message_text = "<p>Bonjour à tous,</p><p><br></p><p>Rappel, pensez à vous inscrire !</p><p><br></p><p>L'équipe d'organisation.</p>";

$input = $v->richtext("new_message")->placeholder("Message...")->min_height(200)->enable_images(false)->required("Le message est vide");
$input->value = $input->value ?: $message_text;
$recipient_type = $v->select("recipient_type")->options(EventRecipientType::options($event->groups->isEmpty()))->label("Destinataires");

if ($v->valid()) {
    $message = $event->conversation->sendMessage($me_user, $input->value);
    MailerFactory::createEventMessageEmail($event, $message, EventRecipientType::from($recipient_type->value), "RAPPEL d'inscription");
    Toast::success("Rappel envoyé 💭");
    redirect("/evenements/$event->id");
}

page("Nouveau rappel pour : " . $event->name)->enableHelp();
?>

<?= actions()->back("/evenements/$event->id") ?>
<form method="post">
    <?= $v ?>
    <?= $recipient_type ?>
    <small>Groupes de l'événement : <?= GroupService::renderTags($event->groups, is_div: false) ?></small>
    <hr>
    <?= $input ?>
    <button type="submit"><i class="fa fa-paper-plane"></i></button>
</form>