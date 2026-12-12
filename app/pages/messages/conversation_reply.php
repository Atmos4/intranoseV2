<?php
restrict_access(Access::$ADD_EVENTS);
$me_user = User::getMain();
$conversation = em()->find(Conversation::class, Router::getParameter("conversation_id"));
if (!$conversation) {
    force_404("Conversation not found");
}
$back = "/messages/conversation/" . $conversation->id;

$v = new Validator(action: "reply_message");
$input = $v->richtext("new_message")->placeholder("Message...")->min_height(200)->enable_images(false)->required("Le message est vide");

if ($v->valid()) {
    $message = $conversation->sendMessage($me_user, $input->value);
    MessageService::sendConversationEmails($conversation, $message);
    Toast::success("Message envoyé 🚀");
    redirect($back);
}

page($conversation->name ? "Nouveau message : " . $conversation->name : "Nouveau message")->css("group_messages.css");
?>
<?= actions()->back($back) ?>
<p><i class="fa fa-info-circle"></i> Ce message sera envoyé à tous les membres des groupes suivants :</p>
<?php MessageService::renderConversationChips($conversation) ?>
<br>
<form method="post">
    <?= $v ?>
    <?= $input->reset() ?>
    <button type="submit"><i class="fa fa-paper-plane"></i></button>
</form>
