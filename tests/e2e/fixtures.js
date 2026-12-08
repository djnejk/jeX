const base=require('@playwright/test');
const {execFileSync}=require('node:child_process');
// Independent scenarios must not exhaust one another's login/IP windows.
// The real limiter stays enabled, including throughout each individual test.
const test=base.test.extend({isolatedRateLimits:[async({},use)=>{
 execFileSync('php',['tools/test-reset-limits.php'],{encoding:'utf8'});
 await use();
},{auto:true}]});
module.exports={test,expect:base.expect};
