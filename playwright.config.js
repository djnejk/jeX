const {defineConfig}=require('@playwright/test');
module.exports=defineConfig({
 testDir:'./tests/e2e',fullyParallel:false,workers:1,timeout:60000,
 use:{baseURL:'http://localhost:3001',headless:true,screenshot:'only-on-failure',trace:'retain-on-failure'},
 webServer:{command:'php tools/test-setup.php && php -S localhost:3001 -t public tools/test-router.php',url:'http://localhost:3001/login',reuseExistingServer:false,timeout:30000},
});
