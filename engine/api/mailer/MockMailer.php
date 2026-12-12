<?php

class MockMailer extends Mailer
{
    public MockedEmail $mockedMail;

    // Only allow new instance with create() function
    public function __construct()
    {
        $this->mockedMail = new MockedEmail();
        $this->global_address = "test@test.fr";
        $this->mockedMail->addresses = [];
    }

    public function createEmail($address, $subject, $content): self
    {
        $this->mockedMail->addresses[] = $address;
        $this->mockedMail->subject = $subject;
        $this->mockedMail->content = $content;
        return $this;
    }

    public function createBulkEmails($addresses, $subject, $content): self
    {
        $this->mockedMail->addresses = $addresses;
        $this->mockedMail->subject = $subject;
        $this->mockedMail->content = $content;
        return $this;
    }

    public function replyTo(string $email, string $name = ""): self
    {
        $this->mockedMail->reply_to = $email;
        return $this;
    }

    public function send(): MailResult
    {
        logger()->debug("MockMailer: sent email to {address} with subject {subject}", [
            "address" => $this->mockedMail->addresses,
            "reply_to" => $this->mockedMail->reply_to,
            "subject" => $this->mockedMail->subject,
            "content" => $this->mockedMail->content,
        ]);
        return MailResult::success();
    }
}

class MockedEmail
{
    public array $addresses;
    public string $subject;
    public string $content;
    public ?string $reply_to = null;
}
