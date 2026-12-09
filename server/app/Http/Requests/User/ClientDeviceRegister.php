<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class ClientDeviceRegister extends FormRequest
{
    public function rules()
    {
        return [
            'device_id' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:32', 'in:android,ios,windows,macos,linux,web,other'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function messages()
    {
        return [
            'device_id.required' => '缺少设备标识。',
            'device_id.regex' => '设备标识格式不正确。',
            'device_id.max' => '设备标识过长。',
            'name.max' => '设备名称过长。',
            'platform.in' => '设备平台不正确。',
            'app_version.max' => '应用版本过长。',
        ];
    }
}
