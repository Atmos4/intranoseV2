<?php
restrict_access();
$event_id = get_route_param('event_id');
$event = em()->find(Event::class, $event_id);
$me_user = User::getMain();
$v = new Validator(action: "new_message");
$input = $v->richtext("new_message")->placeholder("Message...")->min_height(200)->enable_images(false)->required("Le message est vide");

if ($v->valid()) {
    $message = $event->conversation->sendMessage($me_user, $input->value);
    MailerFactory::createEventMessageEmail($event, $message, EventRecipientType::REGISTERED_USERS);
    Toast::success("Message envoyé 🚀");
    redirect("/evenements/$event->id");
}

page("Nouveau message d'évenement")->enableHelp();
?>

<?= actions()->back("/evenements/$event->id") ?>
<p><i class="fa fa-info-circle"></i> Ce message sera envoyé à tous les utilisateurs inscrits à l'événement.</p>
<form method="post">
    <?= $v ?>
    <?= $input->reset() ?>
    <button type="submit"><i class="fa fa-paper-plane"></i></button>
</form>