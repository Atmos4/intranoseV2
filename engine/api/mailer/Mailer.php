<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

class MailResult
{
    public bool $success = false;
    public string $message = "";
    public function __construct($success, $message)
    {
        $this->success = $success;
        $this->message = $message;
    }
    public static function success($message = "")
    {
        return new MailResult(true, $message);
    }

    public static function error($message = "")
    {
        return new MailResult(false, $message);
    }
}

class Mailer extends FactoryDependency
{
    public PHPMailer $mail;

    // Only allow new instance with create() function
    public function __construct()
    {
        $this->mail = new PHPMailer();
        $this->mail->CharSet = "UTF-8";
        $this->mail->SMTPDebug = SMTP::DEBUG_OFF;
        $this->mail->isSMTP();
        $this->mail->isHTML(true);
        $this->mail->Host = env("MAIL_HOST");
        $this->mail->SMTPAuth = true;
        $this->mail->Username = env("MAIL_USER");
        $this->mail->Password = env("MAIL_PASSWORD");
        $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $this->mail->Port = 465;
        $this->mail->setFrom(env("MAIL_USER"), config("name", "Intranose"));

        // DKIM - not using for now
        if (env("USE_DKIM")) {
            $this->mail->DKIM_domain = env("DKIM_DOMAIN");
            $this->mail->DKIM_private = base_path() . "/.secrets/" . env("DKIM_FILENAME"); // Make sure to protect the key from being publicly accessible!
            $this->mail->DKIM_selector = env("DKIM_SELECTOR");
            $this->mail->DKIM_passphrase = env("DKIM_PASSPHRASE");
            $this->mail->DKIM_identity = $this->mail->From;
        }
    }

    public static function getGlobalAddress()
    {
        return env("MAIL_GLOBAL_ADDRESS") ?? "devs@nose42.fr";
    }

    public function createEmail($address, $subject, $content): self
    {
        $this->mail->addAddress($address);
        $this->mail->Subject = $subject;
        $this->mail->Body = $content;
        return $this;
    }

    public function createBulkEmails($addresses, $subject, $content): self
    {
        foreach ($addresses as $email => $name) {
            $this->mail->addBCC($email, $name);
        }
        $this->mail->Subject = $subject;
        $this->mail->Body = $content;
        return $this;
    }

    public function replyTo(string $email, string $name = ""): self
    {
        $this->mail->addReplyTo($email, $name);
        return $this;
    }

    public function send(): MailResult
    {
        try {
            $this->mail->send();
            return MailResult::success();
        } catch (Exception $e) {
            return MailResult::error("Message could not be sent. Mailer Error: {$this->mail->ErrorInfo}");
        }
    }
}

class MailHelper
{
    // Shamelessly taken from StackOverflow
    public static function obfuscate($email)
    {
        $em = explode("@", $email);
        $name = implode('@', array_slice($em, 0, count($em) - 1));
        $len = floor(strlen($name) / 2);

        return substr($name, 0, $len) . str_repeat('*', $len) . "@" . end($em);
    }
}
