<?php

namespace App\Controllers;

use App\Models\ProjectManagerModel;
use App\Models\UserModel;
use App\Libraries\LoginThrottle;

class Auth extends BaseController
{
    public function login()
    {
        return view('auth/login');
    }

    public function attempt()
    {
        $rules = [
            'employee_id' => ['label' => 'Employee ID', 'rules' => 'required|alpha_numeric|max_length[20]'],
            'password'    => ['label' => 'Password', 'rules' => 'required|max_length[100]'],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        // 5 failed attempts a minute per IP.
        $ip = $this->request->getIPAddress();
        if (LoginThrottle::tooMany('web', $ip)) {
            return redirect()->back()->withInput()->with('error', 'Too many failed attempts. Wait a minute and try again.');
        }

        $user = (new UserModel())->verifyCredentials(
            (string) $this->request->getPost('employee_id'),
            (string) $this->request->getPost('password')
        );

        if ($user === null) {
            LoginThrottle::fail('web', $ip);

            return redirect()->back()->withInput()->with('error', 'Employee ID or password is incorrect.');
        }

        session()->regenerate(true);
        session()->set('user', [
            'id'          => (int) $user['id'],
            'employee_id' => $user['employee_id'],
            'name'        => $user['name'],
            'role'        => $user['role'],
            'via'         => 'Employee ID',
            'projects'    => array_map('intval', array_column(
                (new ProjectManagerModel())->select('project_id')->where('user_id', $user['id'])->findAll(),
                'project_id'
            )),
        ]);

        $to = session('redirect_after_login') ?? url_to('planner');
        session()->remove('redirect_after_login');

        return redirect()->to($to);
    }

    /** Microsoft Entra ID is not wired up in the local build. */
    public function microsoft()
    {
        return redirect()->route('login')->with('error', 'Microsoft sign-in is not configured in this local build. Use your Employee ID.');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->route('login');
    }
}
