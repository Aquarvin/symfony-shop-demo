<?php

namespace App\DataFixtures;

use App\Entity\Product;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $products = [
            ['name' => 'Wireless Mouse', 'description' => 'Ergonomic wireless mouse with USB receiver', 'priceCents' => 1999, 'stock' => 50],
            ['name' => 'Mechanical Keyboard', 'description' => 'RGB backlit mechanical keyboard', 'priceCents' => 7999, 'stock' => 20],
            ['name' => 'USB-C Hub', 'description' => '7-in-1 USB-C hub with HDMI and card reader', 'priceCents' => 3499, 'stock' => 35],
        ];

        foreach ($products as $data) {
            $product = new Product();
            $product->setName($data['name']);
            $product->setDescription($data['description']);
            $product->setPriceCents($data['priceCents']);
            $product->setStock($data['stock']);
            $product->setCreatedAt(new \DateTimeImmutable());

            $manager->persist($product);
        }

        $manager->flush();
    }
}
