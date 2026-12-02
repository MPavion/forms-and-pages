<?php

namespace Tests;

use App\Models\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A small published form: name, email, an optional document and the agreement tick. */
    protected function makeForm(array $attributes = []): Form
    {
        $form = Form::create($attributes + [
            'name' => 'Quote', 'headline' => 'Get a quote', 'thank_you' => 'Thanks, all done.',
            'steps' => [
                ['title' => 'About you', 'fields' => [
                    ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'required' => true, 'prefill' => 'first_name'],
                    ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true, 'prefill' => 'email'],
                ]],
                ['title' => 'Documents', 'fields' => [
                    ['key' => 'bill', 'type' => 'file', 'label' => 'A recent bill'],
                    ['key' => 'consent', 'type' => 'checkbox', 'label' => 'Agreement', 'required' => true,
                        'options' => [['value' => 'yes', 'label' => 'I agree to be contacted about my quote.']]],
                ]],
            ],
        ]);
        $form->publish();

        return $form->fresh();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password-1',
            'is_admin' => true, 'workspace_id' => Workspace::main()->id]);
    }
}
