<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Services\SettingsService;
use CodeIgniter\HTTP\ResponseInterface;

class SettingController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new SettingsService())->listEditable()));
    }

    public function update(): ResponseInterface
    {
        return $this->run(function () {
            $updated = (new SettingsService())->update($this->input(), (int) session()->get('user_id'));
            return $this->respond($updated);
        });
    }
}
