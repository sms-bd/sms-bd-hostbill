<?php

class smsnetbd_sms extends NotificationModule
{

    protected $version     = "2.2025-10-22";
    protected $modname     = "sms.net.bd SMS Notifications";
    protected $description = "Send SMS notifications via sms.net.bd gateway for staff and clients.";

    protected $configuration = [
        "API Key"      => [
            "value"       => "",
            "type"        => "input",
            "description" => "Your API Key from sms.net.bd panel",
        ],
        "Sender ID"    => [
            "value"       => "",
            "type"        => "input",
            "description" => "Approved Sender ID (optional)",
        ],
    ];

    public function install()
    {
        // $admin_field   = ["name" => "Mobile phone number", "code" => "mobilephone", "type" => "input"];
        // $fieldsmanager = HBLoader::LoadModel("EditAdmins/AdminFields");
        // $fieldsmanager->addField($admin_field);
        hbm_log_system("Installed SMSNETBD module and added admin field", "smsnetbd");
    }

    public function getClientAddress(array $client)
    {
        return $this->phone($client);
    }

    public function notify($address, $message, array $details)
    {
        if (! $address) {
            hbm_log_system("notify(): Missing destination address", "smsnetbd");
            return false;
        }
        return $this->_send($address, $message);
    }

    public function notifyAdmin($admin_id, $subject, $message)
    {
        $editadmins = HBLoader::LoadModel("EditAdmins");
        $admin      = $editadmins->getAdminDetails($admin_id);
        if (! $admin) {
            hbm_log_system("notifyAdmin(): Invalid admin ID {$admin_id}", "smsnetbd");
            return false;
        }
        return $this->_send($admin["mobilephone"] ?? "", $message);
    }

    public function notifyClient($client_id, $subject, $message)
    {
        $clients = HBLoader::LoadModel("Clients");
        $client  = $clients->getClient($client_id);
        if (! $client) {
            hbm_log_system("notifyClient(): Invalid client ID {$client_id}", "smsnetbd");
            return false;
        }
        return $this->_send($this->phone($client), $message);
    }

    public function sendClientSMS($to, $from, $text)
    {
        $this->configuration["Sender ID"]["value"] = $from;
        hbm_log_system("sendClientSMS(): Sending SMS to {$to} with custom sender {$from}", "smsnetbd");
        return $this->_send($to, $text);
    }

    private function phone($person)
    {
        $mobile = $person["mobilephone"] ?? "";
        return $mobile === null || (is_string($mobile) && trim($mobile) === "") ? ($person["phonenumber"] ?? "") : $mobile;
    }

    private function _send($number, $message)
    {
        if (! is_scalar($number) || ! preg_match('/^\+?[0-9 ()-]+$/D', trim((string) $number))) {
            hbm_log_system("_send(): Invalid destination number", "smsnetbd");
            return false;
        }
        $number = preg_replace('/[ ()-]/', '', trim((string) $number));
        if (! preg_match('/^(?:\+?880|0)(1[3-9][0-9]{8})$/D', $number, $matches)) {
            hbm_log_system("_send(): Invalid destination number", "smsnetbd");
            return false;
        }
        $number = '880' . $matches[1];
        $api_key = trim($this->configuration["API Key"]["value"]);
        $sender  = trim($this->configuration["Sender ID"]["value"]);

        if (! $api_key) {
            hbm_log_system("_send(): API Key not configured", "smsnetbd");
            return false;
        }

        $params = [
            "api_key" => $api_key,
            "msg"     => $message,
            "to"      => $number,
        ];
        if ($sender) {
            $params["sender_id"] = $sender;
        }

        hbm_log_system("_send(): Sending SMS to {$number} with message: {$message}", "smsnetbd");

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://api.sms.net.bd/sendsms");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $ret = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if (! $ret) {
            $this->addError("SMSNETBD error: " . $err);
            hbm_log_system("_send(): CURL Error - " . $err, "smsnetbd");
            return false;
        }

        $resp = json_decode($ret, true);
        if (isset($resp["error"]) && $resp["error"] == 0) {
            hbm_log_system("_send(): SMS sent successfully to {$number}", "smsnetbd");
            return true;
        } else {
            $errorMsg = $resp["msg"] ?? "Unknown error";
            $this->addError("SMSNETBD API Error: " . $errorMsg);
            hbm_log_system("_send(): API Error - {$errorMsg}", "smsnetbd");
            return false;
        }
    }
}
